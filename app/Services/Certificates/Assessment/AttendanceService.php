<?php

namespace App\Services\Certificates\Assessment;

use App\Enums\AttendanceStatus;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Attendance;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\Room;
use App\Models\Academic\TimeSlot;
use App\Models\Platform\Setting;
use App\Models\User;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Enrollment\ItemSlots;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Simple attendance: one row per course run and day. The screen lists the students of one room and slot for one day
 * (default: the slot running now) and one tap sets present / absent / late / leave.
 */
final class AttendanceService
{
    /** @return CarbonImmutable now in the institute's time zone */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now((string) Setting::lookup('locale.timezone', config('app.timezone', 'UTC')));
    }

    /** @return Collection<int, TimeSlot> active slots of the current branch in time order */
    public function slots(): Collection
    {
        return TimeSlot::query()->where('is_active', true)->orderBy('starts_at')->orderBy('sort')->get();
    }

    /** @return Collection<int, Room> */
    public function rooms(): Collection
    {
        return Room::query()->where('is_active', true)->orderBy('name')->get();
    }

    /** The slot whose time window contains `$at` (null outside class hours). */
    public function slotAt(Collection $slots, CarbonInterface $at): ?TimeSlot
    {
        $t = $at->format('H:i:s');

        return $slots->first(fn (TimeSlot $s) => $s->starts_at <= $t && $t < $s->ends_at);
    }

    /**
     * Course runs held in `$room` during `$slot` on `$date` (every hour the run occupies counts: see ItemSlots).
     *
     * @return Collection<int, EnrollmentItem> with student, course and the day's attendance loaded
     */
    public function runs(User $user, string $date, string $roomId, string $slotId): Collection
    {
        $slot = $this->slots()->firstWhere('id', $slotId);
        if ($slot === null || $this->closed($slot->company_id, $slot->branch_id, $date)) {
            return new Collection;
        }
        $hours = app(ItemSlots::class);

        return ItemAccess::query($user)
            ->where('enrollment_items.room_id', $roomId)
            ->whereNotNull('enrollment_items.slot_id')
            ->whereIn('enrollment_items.status', ['planned', 'running', 'done'])
            ->whereDate('enrollment_items.starts_on', '<=', $date)
            ->whereDate('enrollment_items.ends_on', '>=', $date)
            ->get()
            ->filter(fn (EnrollmentItem $it) => in_array($slotId, $hours->ids($slot->branch_id, $it), true))
            ->load(['enrollment.student', 'course', 'attendance' => fn ($q) => $q->whereDate('date', $date)])
            ->sortBy(fn (EnrollmentItem $it) => $it->enrollment->student->first_name.' '.$it->enrollment->student->last_name)
            ->values();
    }

    /** Weekly off day or holiday: no classes, no attendance. */
    public function closed(string $companyId, ?string $branchId, string $date): bool
    {
        return ! WorkingCalendar::for($companyId, $branchId)->isWorkingDay($date);
    }

    public function mark(EnrollmentItem $item, string $date, AttendanceStatus $status, User $by): Attendance
    {
        $day = CarbonImmutable::parse($date)->startOfDay();

        if ($day->isAfter($this->now()->startOfDay())) {
            throw new RuleViolation('attendance_future', __('Attendance cannot be marked for a future day.'));
        }

        if ($day->isBefore($item->starts_on->startOfDay()) || $day->isAfter($item->ends_on->endOfDay())) {
            throw new RuleViolation('attendance_outside_run', __('This course run does not meet on that day.'));
        }

        if ($this->closed($item->company_id, $item->enrollment->branch_id, $day->toDateString())) {
            throw new RuleViolation('attendance_closed', __('The institute is closed on that day, so there is no attendance.'));
        }

        return DB::transaction(function () use ($item, $day, $status, $by) {
            $row = Attendance::query()->where('enrollment_item_id', $item->id)->whereDate('date', $day->toDateString())->first() ?? new Attendance;
            $row->forceFill([
                'id' => $row->id ?? (string) Str::uuid7(),
                'enrollment_item_id' => $item->id,
                'date' => $day->toDateString(),
                'status' => $status->value,
                'marked_by' => $by->id,
            ])->save();

            return $row;
        });
    }

    /** @param  list<EnrollmentItem>|Collection<int, EnrollmentItem>  $items */
    public function markMany(iterable $items, string $date, AttendanceStatus $status, User $by): int
    {
        $n = 0;
        foreach ($items as $item) {
            $this->mark($item, $date, $status, $by);
            $n++;
        }

        return $n;
    }

    /** Attendance percentage of a course run so far (present + late count as attended). */
    public static function percent(EnrollmentItem $item): ?float
    {
        $rows = $item->attendance;
        $total = $rows->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Absent, AttendanceStatus::Late])->count();

        return $total === 0 ? null : round($rows->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late])->count() / $total * 100, 1);
    }
}
