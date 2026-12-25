<?php

namespace App\Services\Enrollment;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Course;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\TimeSlot;
use Carbon\CarbonImmutable;

/**
 * A student may attend several programmes at the same time (a computer diploma + Spoken English + an IELTS short course), but
 * can never sit in two classes at once. This compares a planned run (date range + clock time of its daily hours) with
 * every OTHER live run (planned/running, with a seat) of the same student, in any branch.
 *
 * Invoices, discounts and price locks stay per enrolment: nothing here touches money.
 */
class StudentTimetable
{
    public function __construct(private readonly CapacityService $capacity, private readonly ItemSlots $itemSlots) {}

    /**
     * First clash of a run with the student's other runs, or null.
     *
     * @return array{course: string, program: string, starts_on: string, ends_on: string, time: string, enrollment_id: string}|null
     */
    public function clash(string $studentId, string $branchId, string $slotId, int $slotCount, string $from, string $to, ?string $excludeEnrollmentId = null, ?array $slotIds = null): ?array
    {
        $wanted = $this->itemSlots->ranges($branchId, (object) ['slot_id' => $slotId, 'slot_count' => $slotCount, 'slot_ids' => $slotIds]);

        // the student's open enrolments (any branch: student timetables cross branches), then their live runs in the period
        $enrolments = Enrollment::allBranches()->where('student_id', $studentId)->whereIn('status', ['active', 'frozen'])
            ->when($excludeEnrollmentId, fn ($q) => $q->whereKeyNot($excludeEnrollmentId))
            ->with('program:id,name')->get(['id', 'branch_id', 'program_id'])->keyBy('id');
        if ($enrolments->isEmpty()) {
            return null;
        }
        $others = EnrollmentItem::query()->whereIn('enrollment_id', $enrolments->keys())->whereNotNull('slot_id')
            ->occupying()->overlapping($from, $to)->orderBy('starts_on')->get();

        foreach ($others as $item) {
            $item->item_branch_id = $enrolments[$item->enrollment_id]->branch_id;
            $item->program_name = $enrolments[$item->enrollment_id]->program?->name;
            $hit = self::overlap($wanted, $this->itemSlots->ranges($item->item_branch_id, $item));
            if ($hit !== null) {
                $course = Course::query()->whereKey($item->course_id)->value('name');

                return [
                    'course' => (string) $course, 'program' => (string) $item->program_name,
                    'starts_on' => $item->starts_on->toDateString(), 'ends_on' => $item->ends_on->toDateString(),
                    'time' => $hit[0].'-'.$hit[1], 'enrollment_id' => $item->enrollment_id,
                ];
            }
        }

        return null;
    }

    /**
     * Refuse a run that clashes, with the clashing course and the nearest slot that is free in the room AND free for the student.
     *
     * @param  array<string, mixed>  $context
     */
    public function assertFree(string $studentId, string $branchId, string $roomId, string $slotId, int $slotCount, string $from, string $to, ?string $excludeEnrollmentId = null, array $context = [], ?array $slotIds = null): void
    {
        $clash = $this->clash($studentId, $branchId, $slotId, $slotCount, $from, $to, $excludeEnrollmentId, $slotIds);
        if ($clash === null) {
            return;
        }

        $suggestion = $this->suggest($studentId, $branchId, $roomId, $slotId, $slotCount, $from, $to, $excludeEnrollmentId);
        $message = __('This student already attends :course (:program) at :time from :from to :to. A student cannot be in two classes at once.', [
            'course' => $clash['course'], 'program' => $clash['program'], 'time' => $clash['time'],
            'from' => CarbonImmutable::parse($clash['starts_on'])->format('d-M-Y'), 'to' => CarbonImmutable::parse($clash['ends_on'])->format('d-M-Y'),
        ]);
        $message .= ' '.($suggestion !== null
            ? __('Free for this student and the room: :slot (free seats: :n).', ['slot' => $suggestion['slot'], 'n' => $suggestion['free']])
            : __('Pick another time slot or a later joining date.'));

        throw new RuleViolation('student_time_clash', $message, $context + ['clash' => $clash, 'suggestion' => $suggestion]);
    }

    /** @return array{slot_id: string, slot: string, free: int}|null */
    public function suggest(string $studentId, string $branchId, string $roomId, string $slotId, int $slotCount, string $from, string $to, ?string $excludeEnrollmentId = null): ?array
    {
        $slots = $this->capacity->branchSlots($branchId)->values();
        $index = (int) $slots->search(fn (TimeSlot $s) => $s->id === $slotId);
        $order = $slots->keys()->reject(fn ($i) => $i === $index)->sortBy(fn ($i) => [abs($i - $index), $i])->values();

        foreach ($order as $i) {
            if ($i + $slotCount > $slots->count()) {
                continue;
            }
            $candidate = $slots[$i];
            if ($this->clash($studentId, $branchId, $candidate->id, $slotCount, $from, $to, $excludeEnrollmentId) !== null) {
                continue;
            }
            $free = $this->capacity->freeSeats($roomId, $candidate->id, $from, $to, $slotCount, $excludeEnrollmentId);
            if ($free > 0) {
                return ['slot_id' => $candidate->id, 'slot' => $candidate->label.' ('.substr((string) $candidate->starts_at, 0, 5).')', 'free' => $free];
            }
        }

        return null;
    }

    /**
     * First of $theirs that overlaps one of $mine ("HH:MM" pairs; back to back is no clash).
     *
     * @param  list<array{0: string, 1: string}>  $mine
     * @param  list<array{0: string, 1: string}>  $theirs
     * @return array{0: string, 1: string}|null
     */
    private static function overlap(array $mine, array $theirs): ?array
    {
        foreach ($theirs as $b) {
            foreach ($mine as $a) {
                if ($a[0] < $b[1] && $b[0] < $a[1]) {
                    return $b;
                }
            }
        }

        return null;
    }
}
