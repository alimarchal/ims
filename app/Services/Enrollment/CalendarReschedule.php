<?php

namespace App\Services\Enrollment;

use App\Enums\DurationUnit;
use App\Enums\EnrollmentItemStatus as Status;
use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\Room;
use App\Models\Billing\Invoice;
use App\Models\Branch;
use App\Notifications\ImsNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingSettings;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The calendar changed (a holiday added, moved or removed, weekly off days): work the dates of every open enrolment out again.
 *
 * Nothing is moved "by one day". Each run knows what was intended (planned_from, or "after the run before it", and its length) and each
 * invoice what it follows (due_offset days after its first course starts, after the last class for the closing fee, or its own due_anchor), so
 * the dates are always a function of the calendar: adding a holiday and removing it again gives the dates from before, in any order.
 *
 * RUNS
 *  - a run that has begun (started before today, or attendance was marked) keeps its first day; its end moves. Done runs never change.
 *  - a run that starts today moves when today is closed; a run never comes back to a day before today.
 *  - a run that comes back needs its seat (and the student's hour): when somebody has it now, the run keeps the later dates (newest
 *    enrolment first) and the office is told. Moving later is never refused: the course has to be finished.
 *
 * INVOICES (amounts never change; paid and void invoices never move)
 *  - scheduled: issue and due date move together. Issued and part-paid: the due date only, never before the issue date.
 *  - coming back never makes a student late: a date that has gone by meanwhile becomes today at the latest. Only when the fee was
 *    already late before the closed day was entered (due_late_since) it goes back to that past date.
 *  - settings billing.holiday_moves_due / holiday_returns_due switch each direction off: courses still follow the calendar.
 *
 * A date chosen by a person (enrolment, "shift schedule", re-join, transfer, edited invoice) IS the intention, so it always wins.
 */
class CalendarReschedule
{
    private const UNPAID = ['scheduled', 'issued', 'partial'];

    /** Result of the last apply() in this request: the screen that changed the calendar tells it to the user. */
    public ?CalendarMove $last = null;

    /** @var array<string, CarbonImmutable> dates worked out for the calendar in use: students share them */
    private array $memo = [];

    public function __construct(private readonly CurrentTenant $tenant, private readonly CapacityService $capacity, private readonly ItemSlots $itemSlots, private readonly AuditLogger $audit) {}

    /** The effect of the calendar as it is now, without writing. $branchId null = every branch. */
    public function preview(string $companyId, ?string $branchId, string $from): CalendarMove
    {
        $move = new CalendarMove;
        $this->branches($companyId, $branchId, fn (string $branch) => $this->plan($companyId, $branch, $from, $move, false));

        return $move;
    }

    public function apply(string $companyId, ?string $branchId, string $from, string $reason): CalendarMove
    {
        if (! app()->runningInConsole() && ! app()->runningUnitTests()) {
            set_time_limit(300); // a big institute on a slow server
        }
        $total = $this->last = new CalendarMove;
        $this->branches($companyId, $branchId, function (string $branch) use ($companyId, $from, $reason, $total) {
            try {
                DB::transaction(function () use ($companyId, $branch, $from, $reason, $total) {
                    $move = new CalendarMove;
                    [$runs, $fees] = $this->plan($companyId, $branch, $from, $move, true);
                    self::write('enrollment_items', ['starts_on' => 'date', 'ends_on' => 'date', 'planned_from' => 'date', 'status' => 'varchar'], array_column($runs, 'row'));
                    self::write('invoices', ['issue_date' => 'date', 'due_date' => 'date', 'due_anchor' => 'date', 'due_late_since' => 'date'], $fees);
                    $this->record($branch, $from, $reason, $runs, $move);
                    $this->tellOffice($companyId, $branch, $from, $move);
                    $total->add($move);
                }, 3);
            } catch (Throwable $e) {
                report($e);
                $total->failed = true;
            }
        });

        return $total;
    }

    private function branches(string $companyId, ?string $branchId, callable $do): void
    {
        $ids = $branchId !== null ? [$branchId] : $this->tenant->runAs($companyId, null, fn () => Branch::query()->orderBy('id')->pluck('id')->all());
        foreach ($ids as $id) {
            $this->tenant->runAs($companyId, $id, fn () => $do($id));
        }
    }

    /**
     * @return array{0: list<array{row: array<string, mixed>, enrollment: Enrollment, moved: bool, code: string, days: int}>, 1: list<array<string, mixed>>} changed runs and invoices
     */
    private function plan(string $companyId, string $branchId, string $from, CalendarMove $move, bool $lock): array
    {
        $this->memo = [];
        $calendar = WorkingCalendar::for($companyId, $branchId);
        if ($lock) {
            $this->capacity->lockRooms($branchId); // same order as booking a seat: rooms first
        }
        $enrollments = Enrollment::query()->with('pacePlan')->where('status', EnrollmentStatus::Active->value) // frozen and inactive ones are laid again on re-join
            ->where(fn ($q) => $q
                // a run of some weeks may end BEFORE the closed day because of it, so those are always looked at
                ->whereIn('id', EnrollmentItem::query()->select('enrollment_id')->occupying()->where(fn ($i) => $i->where('ends_on', '>=', $from)->orWhereIn('length_unit', ['weeks', 'months'])))
                ->orWhereIn('id', Invoice::query()->select('enrollment_id')->whereIn('status', self::UNPAID)->where('due_date', '>=', $from)))
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('id');
        if ($enrollments->isEmpty()) {
            return [[], []];
        }
        $items = EnrollmentItem::query()->with(['course', 'slot'])->whereIn('enrollment_id', $enrollments->keys())
            ->orderBy('enrollment_id')->orderBy('sequence')->when($lock, fn ($q) => $q->lockForUpdate())->get()->groupBy('enrollment_id');
        $enrollments = $enrollments->intersectByKeys($items); // an enrolment without courses has nothing to follow
        if ($enrollments->isEmpty()) {
            return [[], []];
        }
        $parallel = DB::table('programs')->whereIn('id', $enrollments->pluck('program_id')->unique())->where('course_mode', 'parallel')->pluck('id', 'id')->all();
        $attended = DB::table('attendance')->whereIn('enrollment_item_id', $items->flatten(1)->where('status', Status::Running)->pluck('id'))
            ->groupBy('enrollment_item_id')->selectRaw('enrollment_item_id, max(date) AS last')->pluck('last', 'enrollment_item_id')->all();

        $keep = [];
        $layout = function (Enrollment $e) use ($items, $calendar, $from, $parallel, $attended, &$keep) {
            return $this->layout($e, $items[$e->id], $calendar, $from, isset($parallel[$e->program_id]), $attended, $keep);
        };
        $plans = $enrollments->map($layout)->all();
        // a seat given away meanwhile: that run stays where it is and its enrolment is laid again, until nobody sits on another's seat
        while (($lost = $this->lostSeats($branchId, $enrollments, $plans, $keep, $move)) !== []) {
            foreach ($lost as $itemId => $enrollmentId) {
                $keep[$itemId] = true;
                $move->kept[$enrollments[$enrollmentId]->student_id] = '';
            }
            foreach (array_unique($lost) as $id) {
                $plans[$id] = $layout($enrollments[$id]);
            }
        }
        if ($move->kept !== []) {
            $move->kept = DB::table('students')->whereIn('id', array_keys($move->kept))->selectRaw("id, trim(concat_ws(' ', first_name, last_name)) AS name")->pluck('name', 'id')->all();
        }

        $today = CarbonImmutable::today()->toDateString();
        $runs = [];
        foreach ($plans as $id => $plan) {
            foreach ($plan as [$item, $start, $end, $intended]) {
                [$a, $b] = [$item->starts_on->toDateString(), $item->ends_on->toDateString()];
                $moved = $a !== $start || $b !== $end;
                if (! $moved && ! isset($keep[$item->id])) {
                    continue;
                }
                $runs[] = ['enrollment' => $enrollments[$id], 'moved' => $moved, 'code' => $item->course->code, 'days' => self::diff($a, $start) ?: self::diff($b, $end), 'row' => [
                    'id' => $item->id, 'starts_on' => $start, 'ends_on' => $end, 'planned_from' => $intended,
                    'status' => $a === $start ? $item->status->value : ($start <= $today ? Status::Running->value : Status::Planned->value),
                ]];
                if ($moved) {
                    $move->students[$enrollments[$id]->student_id] = true;
                }
            }
        }
        $moved = array_filter($runs, fn ($r) => $r['moved']);
        $move->runs = count($moved);
        $move->enrollments = count(array_unique(array_map(fn ($r) => $r['enrollment']->id, $moved)));

        return [$runs, $this->fees($branchId, $enrollments, $plans, $calendar, $move, $lock)];
    }

    /**
     * New dates of every run of one enrolment.
     *
     * @param  Collection<int, EnrollmentItem>  $items
     * @param  array<string, string>  $attended  run => last day with attendance
     * @param  array<string, true>  $keep  runs that may not come back (their seat is taken)
     * @return list<array{0: EnrollmentItem, 1: string, 2: string, 3: ?string}> run, first day, last day, planned_from
     */
    private function layout(Enrollment $e, Collection $items, WorkingCalendar $calendar, string $from, bool $parallel, array $attended, array $keep): array
    {
        $today = CarbonImmutable::today()->toDateString();
        $parallel = $parallel && $items->count() > 1;
        $next = null; // first day the following run may start
        $out = [];
        foreach ($items as $item) {
            [$start, $end] = [$item->starts_on->toDateString(), $item->ends_on->toDateString()];
            $next = $parallel ? null : $next;
            $fixed = ! in_array($item->status, [Status::Planned, Status::Running], true)
                || ($end < $from && in_array($item->length_unit, [null, DurationUnit::Days], true) && ($next === null || $start >= $next));
            $intended = $item->planned_from?->toDateString() ?? ($next === null ? $start : null);
            if (! $fixed) {
                if ($start >= $today && ! isset($attended[$item->id])) {
                    $new = $this->open($calendar, max($next ?? '', $intended ?? ''));
                    if ($new < $start) {
                        $new = isset($keep[$item->id]) ? $intended = $start : max($new, min($start, $this->open($calendar, $today)));
                    }
                    $start = $new;
                }
                $end = max($this->lastDay($e, $item, $calendar, $start, $parallel), $attended[$item->id] ?? '');
            }
            $out[] = [$item, $start, $end, $intended];
            $after = $this->open($calendar, CarbonImmutable::parse($end)->addDay()->toDateString());
            $next = max($next ?? '', $after);
        }

        return $out;
    }

    private function lastDay(Enrollment $e, EnrollmentItem $item, WorkingCalendar $calendar, string $start, bool $parallel): string
    {
        $course = $item->course;
        if ($item->length_value === null && $parallel && $course->hours_per_day === null && $item->slot !== null) {
            $course = clone $course; // its share of the day; runs share one Course object
            $course->hours_per_day = $item->slot_count * CapacityService::slotMinutes($item->slot) / 60;
        }
        $key = implode('|', [$start, ...($item->length_value !== null ? [$item->length_value, $item->length_unit->value] : [$course->id, $e->pace_plan_id, $course->hours_per_day])]);

        return $this->memo[$key] ??= $item->lastDay($e->pacePlan, $calendar, CarbonImmutable::parse($start), $course)->toDateString();
    }

    private function open(WorkingCalendar $calendar, string $day): string
    {
        return $this->memo[$day] ??= $calendar->firstWorkingDayFrom($day)->toDateString();
    }

    /**
     * Runs that come back to a seat (or, for the student, an hour) somebody else has now. The limit of an hour that was already
     * overbooked is what it holds today: coming back never makes it worse.
     *
     * @param  Collection<string, Enrollment>  $enrollments
     * @param  array<string, list<array{0: EnrollmentItem, 1: string, 2: string}>>  $plans
     * @param  array<string, true>  $keep
     * @return array<string, string> run => enrolment
     */
    private function lostSeats(string $branchId, Collection $enrollments, array $plans, array $keep, CalendarMove $move): array
    {
        $rooms = Room::query()->get(['id', 'name', 'capacity'])->keyBy('id');
        $old = $new = $claims = [];
        $add = function (array &$days, string $key, string $from, string $to) {
            $days[$key][$from] = ($days[$key][$from] ?? 0) + 1;
            $end = CarbonImmutable::parse($to)->addDay()->toDateString();
            $days[$key][$end] = ($days[$key][$end] ?? 0) - 1;
        };
        $keys = fn (EnrollmentItem $i, string $student) => array_merge(...array_map(fn ($s) => ["r|{$i->room_id}|{$s}", "s|{$student}|{$s}"], $this->itemSlots->ids($branchId, $i)));

        foreach ($plans as $id => $plan) {
            foreach ($plan as [$item, $start, $end]) {
                if ($item->room_id === null || ! in_array($item->status, [Status::Planned, Status::Running], true)) {
                    continue;
                }
                $a = $item->starts_on->toDateString();
                foreach ($keys($item, $enrollments[$id]->student_id) as $key) {
                    $add($old, $key, $a, $item->ends_on->toDateString());
                    $add($new, $key, $start, $end);
                    if ($start < $a && ! isset($keep[$item->id])) {
                        $claims[$key][] = [$start, min($end, CarbonImmutable::parse($a)->subDay()->toDateString()), $item->id, $id];
                    }
                }
            }
        }
        // runs outside this move (ended before the change, or of enrolments that are not open) keep their seat as well
        $others = EnrollmentItem::query()->join('enrollments as e', 'e.id', '=', 'enrollment_items.enrollment_id')->where('e.branch_id', $branchId)->whereNotNull('room_id')
            ->whereIn('enrollment_items.status', ['planned', 'running'])->whereNotIn('enrollment_id', $enrollments->keys())->get(['enrollment_items.*', 'e.student_id']);
        foreach ($others as $item) {
            foreach ($keys($item, $item->student_id) as $key) {
                $add($old, $key, $item->starts_on->toDateString(), $item->ends_on->toDateString());
                $add($new, $key, $item->starts_on->toDateString(), $item->ends_on->toDateString());
            }
        }

        $lost = [];
        $move->overfull = [];
        foreach ($new as $key => $days) {
            [$kind, $who] = explode('|', $key);
            $limit = max($kind === 'r' ? (int) $rooms[$who]->capacity : 1, max(self::levels($old[$key])));
            foreach (self::levels($days) as $day => $count) {
                if ($count <= $limit) {
                    continue;
                }
                $free = array_values(array_filter($claims[$key] ?? [], fn ($c) => $c[0] <= $day && $c[1] >= $day && ! isset($lost[$c[2]])));
                usort($free, fn ($x, $y) => $y[3] <=> $x[3]); // newest enrolment first
                foreach (array_slice($free, 0, $count - $limit) as $c) {
                    $lost[$c[2]] = $c[3];
                }
                if ($kind === 'r' && count($free) < $count - $limit) {
                    $move->overfull[$who] = $rooms[$who]->name;
                }
            }
        }

        return $lost;
    }

    /** Students at once from each day on which the number changes. @param array<string, int> $changes @return array<string, int> */
    private static function levels(array $changes): array
    {
        ksort($changes);
        $now = 0;

        return array_map(function (int $n) use (&$now) {
            return $now += $n;
        }, $changes);
    }

    /**
     * New dates of the unpaid invoices.
     *
     * @param  Collection<string, Enrollment>  $enrollments
     * @param  array<string, list<array{0: EnrollmentItem, 1: string, 2: string}>>  $plans
     * @return list<array<string, mixed>>
     */
    private function fees(string $branchId, Collection $enrollments, array $plans, WorkingCalendar $calendar, CalendarMove $move, bool $lock): array
    {
        $settings = BillingSettings::for($enrollments->first()->company_id, $branchId);
        [$moves, $returns] = [$settings->holidayMovesDue(), $settings->holidayReturnsDue()];
        if (! $moves && ! $returns) {
            return [];
        }
        $today = CarbonImmutable::today()->toDateString();
        $invoices = Invoice::query()->whereIn('enrollment_id', $enrollments->keys())->whereNotNull('due_offset')
            ->whereIn('status', self::UNPAID)
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $lines = DB::table('invoice_lines as l')->join('fee_types as f', 'f.id', '=', 'l.fee_type_id')->whereIn('l.invoice_id', $invoices->pluck('id'))
            ->get(['l.invoice_id', 'l.enrollment_item_id', 'f.kind'])->groupBy('invoice_id');
        $rows = [];

        foreach ($invoices as $inv) {
            $plan = $plans[$inv->enrollment_id];
            $mine = $lines[$inv->id] ?? collect();
            $courses = $mine->pluck('enrollment_item_id')->filter()->flip();
            $first = $courses->isEmpty() ? null : collect($plan)->first(fn ($r) => $courses->has($r[0]->id)); // several courses on one invoice: the first one counts
            $closing = $mine->whereIn('kind', ['diploma', 'exam', 'other'])->isNotEmpty();
            $anchor = $inv->due_anchor?->toDateString();
            $follows = $anchor !== null ? null : ($first !== null ? $first[1] : ($courses->isEmpty() && $closing ? end($plan)[2] : null));

            [$issue, $due] = [$inv->issue_date->toDateString(), $inv->due_date->toDateString()];
            $scheduled = $inv->status === InvoiceStatus::Scheduled;
            $anchor ??= $follows === null ? $due : null;
            $new = $anchor ?? CarbonImmutable::parse($follows)->addDays($inv->due_offset)->toDateString();
            $new = $scheduled ? $new : max($new, $issue);
            $new = $calendar->isHoliday($new) ? $this->open($calendar, $new) : $new;
            $late = $inv->due_late_since?->toDateString();
            if ($new === $due || ! ($new > $due ? $moves : $returns)) {
                continue;
            }
            if ($new > $due) {
                $late ??= $due < $today ? $due : null;
            } else {
                if ($new < $today && $late === null) {
                    $anchor = $new = min($due, $this->open($calendar, $today)); // the day has gone by: the student does not become late through this
                }
                $new = $late === null ? $new : max($new, $late);
                $late = $new === $late ? null : $late;
                if ($new === $due) {
                    continue;
                }
            }
            $days = self::diff($due, $new);
            if ($scheduled) {
                if ($follows !== null && $issue > $today) { // once its day has come it is issued tonight; never back to a day that has gone by
                    $issue = max(CarbonImmutable::parse($issue)->addDays($days)->toDateString(), $today);
                }
                $issue = min($issue, $new);
            }
            $rows[] = ['id' => $inv->id, 'issue_date' => $issue, 'due_date' => $new, 'due_anchor' => $anchor, 'due_late_since' => $late];
            $move->fee($inv->student_id, $days, (float) $inv->fine_total > 0);
        }

        return $rows;
    }

    /** One statement for many rows. @param array<string, string> $columns name => SQL type @param list<array<string, mixed>> $rows with id */
    private static function write(string $table, array $columns, array $rows): void
    {
        $set = implode(', ', array_map(fn ($c) => "{$c} = v.{$c}", array_keys($columns)));
        $tuple = '(?::uuid, '.implode(', ', array_map(fn ($type) => "?::{$type}", $columns)).')';
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::update("UPDATE {$table} t SET {$set}, updated_at = now() FROM (VALUES ".implode(', ', array_fill(0, count($chunk), $tuple)).') v (id, '.implode(', ', array_keys($columns)).') WHERE t.id = v.id',
                array_merge(...array_map(fn ($r) => [$r['id'], ...array_map(fn ($c) => $r[$c], array_keys($columns))], $chunk)));
        }
    }

    /** Audit trail: one line per enrolment (its page shows why the dates moved) and one for the office with the numbers, per direction. */
    private function record(string $branchId, string $from, string $reason, array $runs, CalendarMove $move): void
    {
        foreach (collect($runs)->where('moved', true)->groupBy(fn ($r) => $r['enrollment']->id) as $mine) {
            $this->audit->log($mine[0]['days'] < 0 ? 'schedule.calendar_return' : 'schedule.calendar_shift', $mine[0]['enrollment'], [
                'from' => $from, 'reason' => $reason, 'moved' => $mine->count(),
                'runs' => $mine->map(fn ($r) => [$r['code'], $r['row']['starts_on'], $r['row']['ends_on']])->all(),
            ]);
        }
        if ($move->isEmpty()) {
            return;
        }
        $back = count($move->back) > count($move->later) || ($move->later === [] && array_sum(array_column($runs, 'days')) < 0);
        $this->audit->log($back ? 'calendar.schedules_returned' : 'calendar.schedules_shifted', null, [
            'from' => $from, 'branch_id' => $branchId, 'reason' => $reason, 'enrollments' => $move->enrollments, 'runs' => $move->runs,
            'students_later' => count($move->later), 'students_back' => count($move->back), 'kept_late' => array_values($move->kept),
        ]);
    }

    private function tellOffice(string $companyId, string $branchId, string $from, CalendarMove $move): void
    {
        if ($move->kept === [] && $move->overfull === []) {
            return;
        }
        $body = [];
        foreach (['en', 'ur'] as $locale) {
            $before = app()->getLocale();
            app()->setLocale($locale);
            $body[$locale] = $move->message(true);
            app()->setLocale($before);
        }
        DB::afterCommit(fn () => Notifier::safely(fn () => app(Notifier::class)->toPermission('schedule.shift', $companyId, $branchId, new ImsNotification('warning',
            ['en' => 'Seats to check after a calendar change', 'ur' => 'کیلنڈر بدلنے کے بعد نشستیں دیکھ لیں'], $body, '/enrollments', 'calendar', $companyId, $branchId,
            'calendar_seats:'.$branchId.':'.$from.':'.now()->format('YmdHi')), excludeActor: false)));
    }

    private static function diff(string $from, string $to): int
    {
        return (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to));
    }
}
