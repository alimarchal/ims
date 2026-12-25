<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\Billing\CreditApplied;
use App\Events\Billing\PaymentPosted;
use App\Events\Billing\PaymentVoided;
use App\Events\Billing\RefundIssued;
use App\Exceptions\RuleViolation;
use App\Models\Billing\CashClosing;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\PaymentAllocation;
use App\Models\Billing\Refund;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\NumberSequenceService;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Receipts (payments) and their spread over invoices.
 *
 *  - collect(): one receipt, numbered per branch+year (gapless), allocated automatically OLDEST DUE FIRST (optionally only over
 *    chosen invoices, optionally including not-yet-issued scheduled invoices = advance for the whole schedule) or manually per
 *    invoice. Partial payments are fine; whatever is not allocated stays on the receipt as the student's credit (advance).
 *  - applyCredit(): spend earlier receipts' credit on open invoices (oldest receipt -> oldest invoice).
 *  - void() / refund(): with reason and permission; a void releases the allocations (invoices become unpaid again).
 * The invoice rows are locked (FOR UPDATE, id order) before money is spread, so two cashiers cannot over-pay one invoice; the
 * database re-checks every invariant (trigger errors are mapped to RuleViolation).
 */
class PaymentService
{
    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly AuditLogger $audit,
        private readonly CurrentTenant $tenant,
    ) {}

    /**
     * @param  array{amount: string|float, method: string, reference?: ?string, received_on?: ?string, mode?: 'auto'|'manual',
     *     invoice_ids?: ?list<string>, allocations?: ?list<array{invoice_id: string, amount: string|float}>, include_scheduled?: bool,
     *     use_credit?: bool}  $d
     */
    public function collect(Student $student, array $d, ?User $actor = null): Payment
    {
        $actor ??= $this->tenant->user() ?? throw new RuleViolation('actor_required', __('A signed-in cashier is required.'));
        $amount = self::money($d['amount']);
        if (Money::cmp($amount, '0') <= 0) {
            throw new RuleViolation('amount_invalid', __('Enter an amount greater than zero.'));
        }
        $method = PaymentMethod::from($d['method']);
        $receivedOn = CarbonImmutable::parse($d['received_on'] ?? CarbonImmutable::today())->startOfDay();
        if ($receivedOn->gt(CarbonImmutable::today())) {
            throw new RuleViolation('date_future', __('A receipt cannot be dated in the future.'));
        }

        return DbRules::guard(fn () => DB::transaction(function () use ($student, $d, $actor, $amount, $method, $receivedOn) {
            $branchId = $this->tenant->branchId() ?? throw new RuleViolation('branch_required', __('Pick a branch first (top bar): a receipt belongs to one branch.'));
            $this->assertDayOpen($branchId, $receivedOn);
            $this->assertMonthOpen($receivedOn);

            $mode = $d['mode'] ?? 'auto';
            $candidates = $this->lockOpenInvoices($student, (bool) ($d['include_scheduled'] ?? false) || $mode === 'manual', $mode === 'manual' ? null : $d['invoice_ids'] ?? null);

            if (! empty($d['use_credit'])) {
                $this->spendCredit($student, $candidates);
                $candidates = $candidates->map(fn (Invoice $i) => $i->refresh())->filter(fn (Invoice $i) => Money::cmp((string) $i->balance, '0') > 0)->values();
            }

            $payment = new Payment([
                'student_id' => $student->id, 'received_on' => $receivedOn->toDateString(), 'method' => $method->value,
                'amount' => $amount, 'reference' => isset($d['reference']) ? mb_substr(trim((string) $d['reference']), 0, 60) ?: null : null,
            ]);
            $payment->branch_id = $branchId;
            $payment->number = $this->numbers->next('receipt', $branchId, $receivedOn);
            $payment->received_by = $actor->id;
            $payment->save();

            $plan = $mode === 'manual' ? $this->manualPlan($candidates, $d['allocations'] ?? [], $amount) : $this->autoPlan($candidates, $amount);
            foreach ($plan as $invoiceId => $part) {
                $a = new PaymentAllocation(['payment_id' => $payment->id, 'invoice_id' => $invoiceId, 'amount' => $part]);
                $a->save();
            }

            $this->audit->log('payment.posted', $payment, ['number' => $payment->number, 'amount' => $amount, 'method' => $method->value,
                'allocated' => array_sum(array_map('floatval', $plan)), 'student' => $student->admission_no]);
            event(new PaymentPosted($payment->id, $payment->company_id, $payment->branch_id));

            return $payment->refresh();
        }));
    }

    /** Spend the student's existing credit on open (issued) invoices of the current branch. Returns the amount applied. */
    public function applyCredit(Student $student, ?array $invoiceIds = null): string
    {
        return DbRules::guard(fn () => DB::transaction(function () use ($student, $invoiceIds) {
            $candidates = $this->lockOpenInvoices($student, $invoiceIds !== null, $invoiceIds);

            return $this->spendCredit($student, $candidates);
        }));
    }

    public function void(Payment $payment, string $reason, ?User $actor = null): Payment
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuleViolation('reason_required', __('A reason is required.'));
        }

        return DbRules::guard(fn () => DB::transaction(function () use ($payment, $reason, $actor) {
            /** @var Payment $p */
            $p = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($p->status === PaymentStatus::Void) {
                throw new RuleViolation('payment_void', DbRules::message('payment_void'));
            }
            $this->assertDayOpen($p->branch_id, $p->received_on);

            $p->forceFill(['status' => PaymentStatus::Void->value, 'voided_at' => now(), 'voided_by' => ($actor ?? $this->tenant->user())?->id,
                'void_reason' => mb_substr($reason, 0, 255)])->save();

            $this->audit->log('payment.voided', $p, ['number' => $p->number, 'amount' => (string) $p->amount, 'reason' => $reason]);
            event(new PaymentVoided($p->id, $reason, $p->company_id, $p->branch_id));

            return $p;
        }));
    }

    /** Pay back (part of) a receipt's unallocated credit. */
    public function refund(Payment $payment, string|float $amount, string $method, string $reason, ?User $actor = null): Refund
    {
        $actor ??= $this->tenant->user() ?? throw new RuleViolation('actor_required', __('A signed-in user is required.'));
        $amount = self::money($amount);
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuleViolation('reason_required', __('A reason is required.'));
        }
        if (Money::cmp($amount, '0') <= 0) {
            throw new RuleViolation('amount_invalid', __('Enter an amount greater than zero.'));
        }

        return DbRules::guard(fn () => DB::transaction(function () use ($payment, $amount, $method, $reason, $actor) {
            /** @var Payment $p */
            $p = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($p->status !== PaymentStatus::Posted) {
                throw new RuleViolation('refund_invalid', DbRules::message('refund_invalid'));
            }
            $today = CarbonImmutable::today();
            $this->assertDayOpen($p->branch_id, $today);
            $this->assertMonthOpen($today);

            $available = $this->unallocated($p);
            if (Money::cmp($amount, $available) > 0) {
                throw new RuleViolation('refund_too_high', __('Only Rs :n of this receipt is unallocated and can be refunded. Void the invoice first to release paid money.', ['n' => number_format((float) $available, 2)]));
            }

            $r = new Refund(['payment_id' => $p->id, 'method' => PaymentMethod::from($method)->value, 'amount' => $amount,
                'refunded_on' => $today->toDateString(), 'reason' => mb_substr($reason, 0, 255)]);
            $r->branch_id = $p->branch_id;
            $r->number = $this->numbers->next('refund', $p->branch_id, $today);
            $r->created_by = $actor->id;
            $r->approved_by = $actor->id;
            $r->save();

            $this->audit->log('refund.issued', $r, ['number' => $r->number, 'receipt' => $p->number, 'amount' => $amount, 'reason' => $reason]);
            event(new RefundIssued($r->id, $r->company_id, $r->branch_id));

            return $r;
        }));
    }

    /** Unallocated money left on one posted receipt (amount - allocations - posted refunds). */
    public function unallocated(Payment $payment): string
    {
        if ($payment->status !== PaymentStatus::Posted) {
            return '0.00';
        }
        $alloc = (string) PaymentAllocation::query()->where('payment_id', $payment->id)->sum('amount');
        $ref = (string) Refund::allBranches()->where('payment_id', $payment->id)->where('status', 'posted')->sum('amount');

        return Money::sub(Money::sub((string) $payment->amount, $alloc), $ref);
    }

    /** Total credit (advance) of a student in the current branch. */
    public function credit(Student|string $student): string
    {
        $id = $student instanceof Student ? $student->id : $student;

        return number_format((float) $this->creditRows($id)->sum('remaining'), 2, '.', '');
    }

    /** Refuse posting/voiding on or before the last closed cash day of the branch. */
    public function assertDayOpen(string $branchId, CarbonImmutable|string $date): void
    {
        $date = CarbonImmutable::parse($date)->toDateString();
        $closed = CashClosing::allBranches()->where('branch_id', $branchId)->where('business_date', '>=', $date)->max('business_date');
        if ($closed !== null) {
            throw new RuleViolation('day_closed', __('The cash book of this branch is closed up to :date. Use a later date or ask the accountant.', ['date' => CarbonImmutable::parse($closed)->format('d-M-Y')]));
        }
    }

    // ------------------------------------------------------------------ internals

    /** Money dated in a closed accounting month could never be posted to the books. */
    private function assertMonthOpen(CarbonImmutable|string $date): void
    {
        $date = CarbonImmutable::parse($date);
        $closed = DB::table('accounting_periods')->where('status', '!=', 'open')
            ->where('company_id', DB::table('companies')->select('accounting_company_id')->where('id', $this->tenant->companyId()))
            ->whereDate('start_date', '<=', $date->toDateString())->whereDate('end_date', '>=', $date->toDateString())->exists();
        if ($closed) {
            throw new RuleViolation('month_closed', __('The accounts of :month are closed. Use a later date or ask the owner to reopen the month.', ['month' => $date->format('m-Y')]));
        }
    }

    /** @return Collection<int, Invoice> locked, oldest due first */
    private function lockOpenInvoices(Student $student, bool $includeScheduled, ?array $only): Collection
    {
        $statuses = [InvoiceStatus::Issued->value, InvoiceStatus::Partial->value];
        if ($includeScheduled) {
            $statuses[] = InvoiceStatus::Scheduled->value;
        }

        $ids = Invoice::query()->where('student_id', $student->id)->whereIn('status', $statuses)
            ->when($only !== null, fn ($q) => $q->whereIn('id', array_values(array_filter((array) $only, 'is_string'))))
            ->orderBy('id')->lockForUpdate()->pluck('id');

        return Invoice::query()->whereIn('id', $ids)->where('balance', '>', 0)
            ->orderBy('due_date')->orderBy('issue_date')->orderBy('id')->get();
    }

    /** @return array<string, string> invoice id => amount */
    private function autoPlan(Collection $invoices, string $amount): array
    {
        $plan = [];
        $left = $amount;
        foreach ($invoices as $inv) {
            if (Money::cmp($left, '0') <= 0) {
                break;
            }
            $part = Money::cmp($left, (string) $inv->balance) >= 0 ? (string) $inv->balance : $left;
            if (Money::cmp($part, '0') > 0) {
                $plan[$inv->id] = Money::add($part, '0');
                $left = Money::sub($left, $part);
            }
        }

        return $plan;
    }

    /** @return array<string, string> */
    private function manualPlan(Collection $invoices, array $rows, string $amount): array
    {
        $byId = $invoices->keyBy('id');
        $plan = [];
        $sum = '0.00';
        foreach ($rows as $row) {
            $part = self::money($row['amount'] ?? 0);
            if (Money::cmp($part, '0') <= 0) {
                continue;
            }
            $inv = $byId->get($row['invoice_id'] ?? '') ?? throw new RuleViolation('allocation_invalid', __('One of the chosen invoices is not open for this student.'));
            if (Money::cmp($part, (string) $inv->balance) > 0) {
                throw new RuleViolation('invoice_overpaid', __('Rs :a is more than the balance Rs :b of invoice :n.', ['a' => $part, 'b' => (string) $inv->balance, 'n' => $inv->number ?? __('(scheduled)')]));
            }
            $plan[$inv->id] = Money::add($plan[$inv->id] ?? '0', $part);
            $sum = Money::add($sum, $part);
        }
        if (Money::cmp($sum, $amount) > 0) {
            throw new RuleViolation('payment_overallocated', __('The amounts given to invoices (Rs :a) are more than the amount received (Rs :b).', ['a' => $sum, 'b' => $amount]));
        }

        return $plan;
    }

    /** @return Collection<int, object{id: string, remaining: string}> posted receipts of the student (current branch) with credit left, oldest first */
    private function creditRows(string $studentId, bool $lock = false): Collection
    {
        $q = Payment::query()->where('student_id', $studentId)->where('status', 'posted')
            ->select(['payments.id', 'payments.amount'])
            ->selectRaw('payments.amount - COALESCE((SELECT sum(a.amount) FROM payment_allocations a WHERE a.payment_id = payments.id), 0)
                - COALESCE((SELECT sum(r.amount) FROM refunds r WHERE r.payment_id = payments.id AND r.status = \'posted\'), 0) AS remaining')
            ->orderBy('received_on')->orderBy('id');
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->get()->filter(fn ($p) => (float) $p->remaining > 0)->values();
    }

    private function spendCredit(Student $student, Collection $invoices): string
    {
        $credits = $this->creditRows($student->id, true);
        $spent = '0.00';
        foreach ($invoices as $inv) {
            $need = (string) $inv->balance;
            foreach ($credits as $c) {
                if (Money::cmp($need, '0') <= 0) {
                    break;
                }
                $have = (string) $c->remaining;
                if (Money::cmp($have, '0') <= 0) {
                    continue;
                }
                $part = Money::cmp($have, $need) >= 0 ? $need : $have;
                $existing = PaymentAllocation::query()->where('payment_id', $c->id)->where('invoice_id', $inv->id)->first();
                if ($existing) {
                    $existing->amount = Money::add((string) $existing->amount, $part);
                    $existing->save();
                } else {
                    (new PaymentAllocation(['payment_id' => $c->id, 'invoice_id' => $inv->id, 'amount' => $part]))->save();
                }
                $c->remaining = Money::sub($have, $part);
                $need = Money::sub($need, $part);
                $spent = Money::add($spent, $part);
                event(new CreditApplied($c->id, $inv->id, $part, $inv->company_id, $inv->branch_id));
            }
        }

        return $spent;
    }

    public static function money(string|float|int|null $v): string
    {
        $s = preg_replace('/[^\d.\-]/', '', (string) $v);

        return number_format(round((float) ($s === '' ? 0 : $s), 2), 2, '.', '');
    }
}
