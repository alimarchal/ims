<?php

namespace App\Services\Lifecycle;

use App\Enums\EnrollmentItemStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Events\Lifecycle\EnrollmentLifecycleChanged;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Lifecycle\LifecycleEvent;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\DbRules;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\Money;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ScheduleRebuilder;
use App\Services\Enrollment\StudentTimetable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Enrolment lifecycle actions: freeze, mark inactive, re-join, drop, complete. ONE database transaction per action:
 * the enrolment row is locked, the expected status is re-checked (a double submit or a parallel change is refused),
 * course runs are paused / skipped / re-booked, invoices are held / voided / released (InvoiceService, so the ledger
 * follows through InvoiceVoided -> AccountingBridge), an optional refund is posted (PaymentService -> RefundIssued),
 * the enrolment history row is written and the student status is re-derived. Anything that fails rolls everything back.
 *
 * Invoice rules (preview shows them; "forced" rows cannot be changed by the user):
 *  - freeze / inactive: scheduled invoices of the paused runs (and the closing fee) are put ON HOLD (forced); issued unpaid
 *    invoices of those runs due on/after the date may be voided (optional, default keep); money already paid is never touched.
 *  - re-join: held invoices are released and follow the new dates.
 *  - drop: every scheduled invoice is voided (forced); issued invoices due on/after the date are voided by default, overdue
 *    and paid ones are kept by default (the user may tick them; paid money then becomes advance credit, refundable).
 *  - complete: scheduled invoices of the runs that will not happen are voided (forced); the closing (certificate) fee stays.
 */
final class LifecycleService
{
    public const ACTIONS = ['freeze', 'inactive', 'rejoin', 'drop', 'complete'];

    /** action => allowed from-statuses and the to-status */
    public const RULES = [
        'freeze' => ['from' => ['active'], 'to' => 'frozen', 'event' => 'frozen'],
        'inactive' => ['from' => ['active', 'frozen'], 'to' => 'inactive', 'event' => 'inactive'],
        'rejoin' => ['from' => ['frozen', 'inactive'], 'to' => 'active', 'event' => 'rejoined'],
        'drop' => ['from' => ['active', 'frozen', 'inactive'], 'to' => 'dropped', 'event' => 'dropped'],
        'complete' => ['from' => ['active', 'frozen', 'inactive'], 'to' => 'completed', 'event' => 'completed'],
    ];

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly PaymentService $payments,
        private readonly ScheduleRebuilder $rebuilder,
        private readonly LifecycleRecorder $recorder,
        private readonly AuditLogger $audit,
        private readonly CapacityService $capacity,
        private readonly StudentTimetable $timetable,
    ) {}

    /** @return list<string> actions possible from the enrolment's current status */
    public static function allowedActions(Enrollment $e): array
    {
        $status = $e->status->value;

        return array_values(array_filter(self::ACTIONS, fn ($a) => in_array($status, self::RULES[$a]['from'], true)));
    }

    /**
     * What the action would do (no writes, except a rolled-back trial run for re-join to show the new dates and seats).
     *
     * @param  array{effective_on?: string, return_on?: ?string}  $in
     * @return array<string, mixed>
     */
    public function preview(Enrollment $e, string $action, array $in, User $user): array
    {
        $this->assertAllowed($e, $action);
        $date = $this->date($e, $action, $in['effective_on'] ?? null);
        $items = $this->items($e);
        $invoices = $this->invoiceRows($e, $items, $action, $date, $user);
        $affected = $items->filter(fn (EnrollmentItem $i) => self::newItemStatus($action, $i->status) !== null);
        $released = '0.00';
        foreach ($invoices as $row) {
            if (in_array($row['default'], ['void'], true)) {
                $released = Money::add($released, $row['paid']);
            }
        }

        $out = [
            'action' => $action,
            'from' => $e->status->value,
            'to' => self::RULES[$action]['to'],
            'effective_on' => $date,
            'items' => $items->map(fn (EnrollmentItem $i) => [
                'id' => $i->id,
                'course' => $i->course?->name,
                'room' => $i->room?->name,
                'slot' => $i->slot?->label,
                'teacher' => $i->teacher?->name,
                'starts_on' => $i->starts_on->toDateString(),
                'ends_on' => $i->ends_on->toDateString(),
                'status' => $i->status->value,
                'new_status' => self::newItemStatus($action, $i->status),
            ])->values()->all(),
            'seats_released' => $affected->filter(fn (EnrollmentItem $i) => $i->room_id !== null && in_array($i->status, [EnrollmentItemStatus::Planned, EnrollmentItemStatus::Running], true))->count(),
            'invoices' => $invoices,
            'credit' => $this->payments->credit($e->student_id),
            'credit_after_default' => Money::add($this->payments->credit($e->student_id), $released),
            'can' => [
                'void' => $user->can('invoices.void'),
                'refund' => $user->can('payments.refund') && in_array($action, ['drop', 'complete'], true),
            ],
            'blocked' => null,
            'rebooked' => [],
        ];

        if ($action === 'rejoin') {
            [$out['rebooked'], $out['blocked']] = $this->trialRejoin($e, $date, $user);
        }

        return $out;
    }

    /**
     * @param  array{effective_on?: string, reason: string, expected_status?: ?string, return_on?: ?string, void_invoice_ids?: list<string>, refund_amount?: string|float|null, refund_method?: ?string}  $in
     */
    public function apply(Enrollment $enrollment, string $action, array $in, User $user): LifecycleEvent
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new RuleViolation('lifecycle_action_invalid', __('Unknown action.'));
        }
        $reason = trim((string) ($in['reason'] ?? ''));
        if (mb_strlen($reason) < 3) {
            throw new RuleViolation('reason_required', __('A reason is required.'));
        }

        return DbRules::guard(fn () => DB::transaction(function () use ($enrollment, $action, $in, $user, $reason) {
            /** @var Enrollment $e */
            $e = Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $from = $e->status->value;

            if (($in['expected_status'] ?? null) !== null && $in['expected_status'] !== $from) {
                throw new RuleViolation('lifecycle_stale', __('This enrolment was changed meanwhile (it is now :status). Reload the page.', ['status' => __(ucfirst($from))]));
            }
            $this->assertAllowed($e, $action);
            $date = $this->date($e, $action, $in['effective_on'] ?? null);
            $to = self::RULES[$action]['to'];

            $items = EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->lockForUpdate()->get();
            $rows = $this->invoiceRows($e, $items, $action, $date, $user);
            // the user's choice for the optional rows; absent = the defaults shown in the preview
            $wanted = array_key_exists('void_invoice_ids', $in) && $in['void_invoice_ids'] !== null
                ? array_flip(array_map('strval', (array) $in['void_invoice_ids'])) : null;
            if ($wanted !== null) {
                $optional = array_column(array_filter($rows, fn ($r) => ! $r['forced'] && $r['options'] !== []), 'id');
                if (array_diff(array_keys($wanted), $optional) !== []) {
                    throw new RuleViolation('lifecycle_void_refused', __('One of the chosen invoices cannot be cancelled here. Reload the preview.'));
                }
            }
            $meta = ['items' => [], 'held' => [], 'released' => [], 'voided' => [], 'refunds' => []];

            // 1. course runs
            $changed = [];
            foreach ($items as $item) {
                $new = self::newItemStatus($action, $item->status);
                if ($new !== null) {
                    $meta['items'][] = ['id' => $item->id, 'from' => $item->status->value, 'to' => $new];
                    $changed[] = $item->id;
                    $item->forceFill(['status' => $new])->save();
                }
            }

            // 2. invoices
            foreach ($rows as $row) {
                $do = $row['forced'] ? $row['default'] : ($wanted === null ? $row['default'] : (isset($wanted[$row['id']]) ? 'void' : 'keep'));
                if ($do === 'keep') {
                    continue;
                }
                if ($do === 'void' && ! $row['forced'] && ! $user->can('invoices.void')) {
                    throw new RuleViolation('forbidden_void', __('You may not void issued invoices. Ask the accountant.'));
                }
                $invoice = Invoice::query()->whereKey($row['id'])->lockForUpdate()->firstOrFail();
                match ($do) {
                    'hold' => $invoice->forceFill(['held_at' => now(), 'held_reason' => mb_substr($reason, 0, 255)])->save(),
                    'release' => $invoice->forceFill(['held_at' => null, 'held_reason' => null])->save(),
                    'void' => $this->invoices->void($invoice, __('Enrolment :action: :reason', ['action' => __($action), 'reason' => $reason]), $user),
                    default => null,
                };
                $meta[match ($do) { 'hold' => 'held', 'release' => 'released', default => 'voided' }][] = ['id' => $row['id'], 'number' => $row['number'], 'total' => $row['total'], 'paid' => $row['paid']];
            }

            // 3. re-join: re-book the paused runs from the return date (seat + timetable checks, unpaid invoices follow)
            if ($action === 'rejoin') {
                $this->rebook($e, $date, $reason);
                $meta['rebooked'] = EnrollmentItem::query()->where('enrollment_id', $e->id)->whereIn('id', $changed)->orderBy('sequence')->get()
                    ->map(fn ($i) => ['id' => $i->id, 'starts_on' => $i->starts_on->toDateString(), 'ends_on' => $i->ends_on->toDateString()])->all();
            }

            // 4. enrolment status
            LifecycleRecorder::$quiet = true;
            try {
                $e->forceFill([
                    'status' => $to,
                    'status_changed_at' => now(),
                    'expected_return_on' => $action === 'freeze' ? ($in['return_on'] ?? null) : null,
                ])->save();
            } finally {
                LifecycleRecorder::$quiet = false;
            }

            // 5. optional refund of advance credit (drop / complete)
            $refund = (string) ($in['refund_amount'] ?? '');
            if ($refund !== '' && (float) $refund > 0) {
                if (! in_array($action, ['drop', 'complete'], true) || ! $user->can('payments.refund')) {
                    throw new RuleViolation('forbidden_refund', __('You may not refund here.'));
                }
                $meta['refunds'] = $this->refund($e->student_id, $refund, (string) ($in['refund_method'] ?? 'cash'), $reason, $user);
            }

            // 6. history + student status
            $event = $this->recorder->enrollmentEvent($e, self::RULES[$action]['event'], $from, $to, $date, $reason,
                $meta + ($action === 'freeze' && ! empty($in['return_on']) ? ['return_on' => $in['return_on']] : []), $user->id);
            $this->recorder->syncStudent($e->student_id, $reason, $user->id);
            $this->audit->log('enrollment.'.self::RULES[$action]['event'], $e, ['from' => $from, 'to' => $to, 'effective_on' => $date, 'reason' => $reason,
                'runs' => count($meta['items']), 'held' => count($meta['held']), 'voided' => count($meta['voided']), 'released' => count($meta['released'])]);

            event(new EnrollmentLifecycleChanged($e->id, $e->student_id, $action, $from, $to, $changed, $e->company_id, $e->branch_id));

            return $event;
        }));
    }

    /* ------------------------------------------------------------------ rules */

    public static function newItemStatus(string $action, EnrollmentItemStatus $s): ?string
    {
        return match ($action) {
            'freeze', 'inactive' => in_array($s, [EnrollmentItemStatus::Planned, EnrollmentItemStatus::Running], true) ? EnrollmentItemStatus::Paused->value : null,
            'rejoin' => $s === EnrollmentItemStatus::Paused ? EnrollmentItemStatus::Planned->value : null,
            'drop' => in_array($s, [EnrollmentItemStatus::Planned, EnrollmentItemStatus::Running, EnrollmentItemStatus::Paused], true) ? EnrollmentItemStatus::Skipped->value : null,
            'complete' => match ($s) {
                EnrollmentItemStatus::Running => EnrollmentItemStatus::Done->value,
                EnrollmentItemStatus::Planned, EnrollmentItemStatus::Paused => EnrollmentItemStatus::Skipped->value,
                default => null,
            },
            default => null,
        };
    }

    private function assertAllowed(Enrollment $e, string $action): void
    {
        if (! isset(self::RULES[$action])) {
            throw new RuleViolation('lifecycle_action_invalid', __('Unknown action.'));
        }
        $status = $e->status->value;
        if ($status === EnrollmentStatus::Completed->value) {
            throw new RuleViolation('enrollment_completed_final', __('This enrolment is completed. To study again, enrol the student in a new course.'));
        }
        if (! in_array($status, self::RULES[$action]['from'], true)) {
            throw new RuleViolation('lifecycle_not_allowed', __('This is not possible while the enrolment is :status.', ['status' => __(ucfirst($status))]));
        }
    }

    /** Validated effective date: stop actions on/before today and not before the enrolment; re-join today .. +180 days. */
    private function date(Enrollment $e, string $action, ?string $value): string
    {
        $today = CarbonImmutable::today();
        $value = $value !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : $today->toDateString();
        $d = CarbonImmutable::parse($value);

        if ($action === 'rejoin') {
            if ($d->lt($today) || $d->gt($today->addDays(180))) {
                throw new RuleViolation('lifecycle_date_invalid', __('The return date must be between today and 6 months from now.'));
            }
        } elseif ($d->gt($today) || $d->lt($e->enrolled_on)) {
            throw new RuleViolation('lifecycle_date_invalid', __('The date must be between the enrolment date and today.'));
        }

        return $d->toDateString();
    }

    /** @return Collection<int, EnrollmentItem> */
    private function items(Enrollment $e): Collection
    {
        return EnrollmentItem::query()->where('enrollment_id', $e->id)->with(['course:id,name,code', 'room:id,name', 'slot:id,label', 'teacher:id,name'])
            ->orderBy('sequence')->get();
    }

    /**
     * Invoice treatment table. default: keep|hold|release|void; forced: the user cannot change it; options: ['void'] when
     * the user may tick "cancel" on a kept invoice (or untick a default void).
     *
     * @param  Collection<int, EnrollmentItem>  $items
     * @return list<array<string, mixed>>
     */
    private function invoiceRows(Enrollment $e, Collection $items, string $action, string $date, User $user): array
    {
        $affected = $items->filter(fn (EnrollmentItem $i) => self::newItemStatus($action, $i->status) !== null)->pluck('id')->all();
        $invoices = Invoice::query()->where('enrollment_id', $e->id)->where('status', '<>', InvoiceStatus::Void->value)
            ->orderBy('due_date')->orderBy('id')->get();
        $links = DB::table('invoice_lines')->whereIn('invoice_id', $invoices->pluck('id'))->whereNotNull('enrollment_item_id')
            ->select('invoice_id', 'enrollment_item_id')->get()->groupBy('invoice_id');
        $rows = [];

        foreach ($invoices as $inv) {
            $itemIds = ($links[$inv->id] ?? collect())->pluck('enrollment_item_id')->unique()->values()->all();
            $course = $itemIds !== [];
            $touches = $course && array_intersect($itemIds, $affected) !== [];
            $held = $inv->getAttribute('held_at') !== null;
            $scheduled = $inv->status === InvoiceStatus::Scheduled;
            $unpaid = (float) $inv->paid_amount <= 0;
            $future = $inv->due_date->toDateString() >= $date;
            $closing = ! $course && $inv->issue_date->toDateString() > $e->enrolled_on->toDateString();
            [$default, $forced, $options] = ['keep', true, []];

            switch ($action) {
                case 'freeze':
                case 'inactive':
                    if ($scheduled && ! $held && ($touches || $closing)) {
                        [$default, $forced] = ['hold', true];
                    } elseif (! $scheduled && $unpaid && $touches && $future) {
                        [$default, $forced, $options] = ['keep', false, ['void']];
                    }
                    break;
                case 'rejoin':
                    if ($held) {
                        [$default, $forced] = ['release', true];
                    }
                    break;
                case 'drop':
                    if ($scheduled) {
                        [$default, $forced] = ['void', true];
                    } else {
                        [$default, $forced, $options] = [$unpaid && $future ? 'void' : 'keep', false, ['void']];
                    }
                    break;
                case 'complete':
                    if ($scheduled && $touches) {
                        [$default, $forced] = ['void', true];
                    } elseif ($held) {
                        [$default, $forced] = ['release', true];
                    } elseif (! $scheduled && $unpaid && $touches) {
                        [$default, $forced, $options] = ['void', false, ['void']];
                    }
                    break;
            }

            if (! $forced && ! $user->can('invoices.void')) {
                [$default, $forced, $options] = ['keep', true, []];
            }

            $rows[] = [
                'id' => $inv->id,
                'number' => $inv->number,
                'status' => $inv->status->value,
                'held' => $held,
                'issue_date' => $inv->issue_date->toDateString(),
                'due_date' => $inv->due_date->toDateString(),
                'total' => (string) $inv->total,
                'paid' => (string) $inv->paid_amount,
                'balance' => (string) $inv->balance,
                'kind' => $course ? 'course' : ($closing ? 'closing' : 'opening'),
                'default' => $default,
                'forced' => $forced,
                'options' => $options,
            ];
        }

        return $rows;
    }

    /** Paused runs (now planned) start again from $from: seats and the student's timetable are checked; unpaid invoices follow. */
    private function rebook(Enrollment $e, string $from, string $reason): void
    {
        if (! EnrollmentItem::query()->where('enrollment_id', $e->id)->where('status', EnrollmentItemStatus::Planned->value)->exists()) {
            return;
        }
        $this->rebuilder->shiftFrom($e, CarbonImmutable::parse($from), __('Re-joined: :reason', ['reason' => $reason]), manual: true);

        // shiftFrom checks seats only for runs whose dates moved; a run that keeps its dates took no seat while paused,
        // so every re-booked run is checked here (rooms locked in a stable order against a parallel enrolment)
        $planned = EnrollmentItem::query()->with('course:id,name')->where('enrollment_id', $e->id)->where('status', EnrollmentItemStatus::Planned->value)
            ->whereNotNull('room_id')->orderBy('sequence')->get();
        foreach ($planned->pluck('room_id')->unique()->sort() as $roomId) {
            $this->capacity->lockRoom($roomId);
        }
        foreach ($planned as $item) {
            $ctx = ['course' => $item->course?->name];
            $this->capacity->assertAvailable($item->room_id, $item->slot_id, $item->starts_on, $item->ends_on, $item->slot_count, $e->id, $ctx);
            $this->timetable->assertFree($e->student_id, $e->branch_id, $item->room_id, $item->slot_id, $item->slot_count,
                $item->starts_on->toDateString(), $item->ends_on->toDateString(), $e->id, $ctx);
        }

        // a run that starts today is running at once (the nightly job does the rest)
        EnrollmentItem::query()->where('enrollment_id', $e->id)->where('status', EnrollmentItemStatus::Planned->value)
            ->where('starts_on', '<=', CarbonImmutable::today()->toDateString())->update(['status' => EnrollmentItemStatus::Running->value, 'updated_at' => now()]);
    }

    /**
     * Re-join trial inside a rolled-back transaction: the new dates, or the reason it cannot happen (e.g. the room is full).
     *
     * @return array{0: list<array<string, mixed>>, 1: ?array{reason: string, message: string, context: array<string, mixed>}}
     */
    private function trialRejoin(Enrollment $e, string $date, User $user): array
    {
        $rebooked = [];
        $blocked = null;
        DB::beginTransaction();
        try {
            EnrollmentItem::query()->where('enrollment_id', $e->id)->where('status', EnrollmentItemStatus::Paused->value)
                ->update(['status' => EnrollmentItemStatus::Planned->value]);
            $this->rebook($e, $date, 'preview');
            $rebooked = EnrollmentItem::query()->where('enrollment_id', $e->id)->whereIn('status', ['planned', 'running'])->with('course:id,name')->orderBy('sequence')->get()
                ->map(fn ($i) => ['id' => $i->id, 'course' => $i->course?->name, 'starts_on' => $i->starts_on->toDateString(), 'ends_on' => $i->ends_on->toDateString()])->all();
        } catch (RuleViolation $v) {
            $blocked = ['reason' => $v->reason, 'message' => $v->getMessage(), 'context' => $v->context];
        } finally {
            DB::rollBack();
        }

        return [$rebooked, $blocked];
    }

    /**
     * Pay back advance credit, newest receipts first, up to $amount.
     *
     * @return list<array{payment: string, amount: string}>
     */
    private function refund(string $studentId, string $amount, string $method, string $reason, User $user): array
    {
        $left = number_format((float) $amount, 2, '.', '');
        $credit = $this->payments->credit($studentId);
        if (Money::cmp($left, $credit) > 0) {
            throw new RuleViolation('refund_too_high', __('Only Rs :n advance credit can be refunded.', ['n' => number_format((float) $credit, 2)]));
        }
        $done = [];
        $payments = Payment::query()->where('student_id', $studentId)->where('status', 'posted')->orderByDesc('received_on')->orderByDesc('id')->lockForUpdate()->get();
        foreach ($payments as $p) {
            if (Money::cmp($left, '0') <= 0) {
                break;
            }
            $free = $this->payments->unallocated($p);
            if (Money::cmp($free, '0') <= 0) {
                continue;
            }
            $take = Money::cmp($free, $left) < 0 ? $free : $left;
            $r = $this->payments->refund($p, $take, $method, $reason, $user);
            $done[] = ['payment' => $p->number, 'refund' => $r->number, 'amount' => $take];
            $left = Money::sub($left, $take);
        }

        return $done;
    }
}
