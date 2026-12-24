<?php

namespace App\Services\Enrollment;

use App\Enums\EnrollmentItemStatus;
use App\Enums\InvoiceStatus;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceLine;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\DbRules;
use App\Services\Calendar\WorkingCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Shift schedule" and re-join: a person moves the not-started part of one schedule. The first planned run starts on the first working day
 * from $from and the rest follow back to back; seats are checked (refusal with a suggestion when the room is full). Done and skipped runs
 * never change, a running run only gets the end its calendar says. Unpaid invoices of the moved runs follow (scheduled: issue + due date;
 * issued/partial: due date); paid invoices and amounts never change here (re-pricing is the fee revision wizard's job).
 *
 * The new dates are the intention from now on (planned_from), so later calendar changes (CalendarReschedule) start from them.
 *
 * Returns the number of runs moved.
 */
class ScheduleRebuilder
{
    public function __construct(private readonly CapacityService $capacity, private readonly AuditLogger $audit, private readonly StudentTimetable $timetable) {}

    public function shiftFrom(Enrollment $enrollment, CarbonInterface $from, string $reason): int
    {
        if (trim($reason) === '') {
            throw new RuleViolation('reason_required', __('A reason is required to shift a schedule.'));
        }

        return DbRules::guard(fn () => DB::transaction(function () use ($enrollment, $from, $reason) {
            /** @var Enrollment $e */
            $e = Enrollment::allBranches()->with('pacePlan')->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $this->capacity->lockRooms($e->branch_id); // before any seat check: locking room by room in course order could deadlock
            $calendar = WorkingCalendar::for($e->company_id, $e->branch_id);
            $from = CarbonImmutable::parse($from->toDateString());
            $items = EnrollmentItem::query()->with(['course', 'slot'])->where('enrollment_id', $e->id)->orderBy('sequence')->lockForUpdate()->get();
            // parallel programmes: every course runs side by side in its own share of the day, so runs never follow each other
            $parallel = DB::table('programs')->where('id', $e->program_id)->value('course_mode') === 'parallel' && $items->count() > 1;
            if ($parallel) {
                foreach ($items as $item) {
                    if ($item->course->hours_per_day === null && $item->slot !== null) {
                        $item->course->hours_per_day = $item->slot_count * CapacityService::slotMinutes($item->slot) / 60;
                    }
                }
            }

            if (! $items->contains(fn ($i) => $i->status === EnrollmentItemStatus::Planned)) {
                throw new RuleViolation('nothing_to_shift', __('Every course of this enrolment has already started: nothing can be shifted.'));
            }

            $cursor = null;      // first day the next run may start
            $moved = [];
            $firstPlanned = true;

            foreach ($items as $item) {
                if ($parallel) {
                    $cursor = null;
                    $firstPlanned = true;
                }
                if (in_array($item->status, [EnrollmentItemStatus::Done, EnrollmentItemStatus::Skipped], true)) {
                    $cursor = self::max($cursor, $calendar->nextWorkingDay($item->ends_on));

                    continue;
                }

                if ($item->status === EnrollmentItemStatus::Running) {
                    if ($item->ends_on->gte($from)) {
                        $end = $item->lastDay($e->pacePlan, $calendar, CarbonImmutable::parse($item->starts_on->toDateString()));
                        if (! $end->equalTo($item->ends_on)) {
                            $moved[] = [$item, $item->starts_on, $end];
                        }
                        $cursor = $calendar->nextWorkingDay($end);
                    } else {
                        $cursor = $calendar->nextWorkingDay($item->ends_on);
                    }

                    continue;
                }

                // planned
                $start = $cursor;
                if ($firstPlanned) {
                    $start = $calendar->firstWorkingDayFrom($from);
                    if ($cursor !== null && $start->lt($cursor)) {
                        throw new RuleViolation('shift_overlaps', __('The new start date overlaps the running course, which ends on :date.', ['date' => $calendar->previousWorkingDay($cursor)->format('d-M-Y')]));
                    }
                }
                $item->forceFill(['planned_from' => $firstPlanned ? $start->toDateString() : null])->save();
                $firstPlanned = false;

                $end = $item->lastDay($e->pacePlan, $calendar, $start);
                if (! $start->equalTo($item->starts_on) || ! $end->equalTo($item->ends_on)) {
                    $moved[] = [$item, $start, $end];
                }
                $cursor = $calendar->nextWorkingDay($end);
            }

            if ($moved === []) {
                return 0;
            }

            // write new dates (sequence order), checking seats
            foreach ($moved as [$item, $start, $end]) {
                if ($item->room_id !== null) {
                    $this->capacity->assertAvailable($item->room_id, $item->slot_id, $start, $end, $item->slot_count, $e->id, ['course' => $item->course->name], $item->slot_ids);
                    $this->timetable->assertFree($e->student_id, $e->branch_id, $item->room_id, $item->slot_id, $item->slot_count,
                        $start->toDateString(), $end->toDateString(), $e->id, ['course' => $item->course->name], $item->slot_ids);
                }
                $item->forceFill(['starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString()])->save();
            }

            $this->moveInvoices($e, array_map(fn ($m) => $m[0]->id, $moved), $items);

            $this->audit->log('schedule.shifted', $e, [
                'from' => $from->toDateString(), 'reason' => $reason, 'moved' => count($moved),
                'runs' => array_map(fn ($m) => [$m[0]->course->code, $m[1]->toDateString(), $m[2]->toDateString()], $moved),
            ]);

            return count($moved);
        }));
    }

    /** @param list<string> $movedIds @param Collection<int, EnrollmentItem> $items every run, by sequence */
    private function moveInvoices(Enrollment $e, array $movedIds, Collection $items): void
    {
        $settings = BillingSettings::for($e->company_id, $e->branch_id);
        $today = CarbonImmutable::today();

        // an invoice for several courses is due with the first of them
        $lines = InvoiceLine::query()->whereIn('enrollment_item_id', $items->pluck('id'))->get(['invoice_id', 'enrollment_item_id'])->groupBy('invoice_id');
        $invoices = Invoice::allBranches()->whereIn('id', $lines->keys())->orderBy('id')->lockForUpdate()->get();
        foreach ($invoices as $inv) {
            $first = $items->first(fn ($i) => $lines[$inv->id]->contains('enrollment_item_id', $i->id));
            if (in_array($first->id, $movedIds, true)) {
                $this->retime($inv, $first->starts_on, $settings->invoiceLeadDays(), $today);
            }
        }

        // closing invoice: an invoice of this enrolment without course lines follows the last run's end
        $closing = Invoice::allBranches()->where('enrollment_id', $e->id)
            ->whereNotIn('id', InvoiceLine::query()->select('invoice_id')->whereNotNull('enrollment_item_id'))
            ->whereIn('id', InvoiceLine::query()->select('invoice_lines.invoice_id')
                ->join('fee_types', 'fee_types.id', '=', 'invoice_lines.fee_type_id')
                ->whereIn('fee_types.kind', ['diploma', 'exam', 'other']))
            ->lockForUpdate()->get();
        foreach ($closing as $inv) {
            $this->retime($inv, $items->last()->ends_on, $settings->closingLeadDays(), $today);
        }
    }

    private function retime(Invoice $inv, CarbonImmutable $due, int $lead, CarbonImmutable $today): void
    {
        if (in_array($inv->status, [InvoiceStatus::Paid, InvoiceStatus::Void], true)) {
            return;
        }
        $inv->forceFill(['due_anchor' => null, 'due_offset' => 0, 'due_late_since' => null]); // from now on it follows its course again

        if ($inv->status === InvoiceStatus::Scheduled) {
            $issue = $due->subDays($lead);
            $issue = $issue->lt($today) ? $today : $issue;
            $issue = $issue->gt($due) ? $due : $issue;
            $inv->forceFill(['issue_date' => $issue->toDateString(), 'due_date' => $due->toDateString()])->save();

            return;
        }

        $inv->forceFill(['due_date' => ($due->lt($inv->issue_date) ? $inv->issue_date : $due)->toDateString()])->save();
    }

    private static function max(?CarbonImmutable $a, CarbonInterface $b): CarbonImmutable
    {
        $b = CarbonImmutable::parse($b->toDateString());

        return $a === null || $b->gt($a) ? $b : $a;
    }
}
