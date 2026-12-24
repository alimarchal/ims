<?php

namespace App\Services\Lifecycle;

use App\Enums\EnrollmentItemStatus as S;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Course;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\Room;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ItemSlots;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a re-join would do, worked out in memory. runs() lays the remaining courses on the calendar exactly as
 * ScheduleRebuilder::shiftFrom() does; blocks() answers "is there a seat, and is the student free?" for MANY enrolments with a
 * fixed number of queries (the bulk preview). It takes no locks: booking itself always goes through LifecycleService::apply().
 * A test compares it with the real (rolled back) re-join, so a change of the rules in one place shows up at once.
 */
final class RejoinForecast
{
    /** @var array<string, CarbonImmutable> last class day per calendar, course, daily hours and start: students share programmes */
    private array $ends = [];

    public function __construct(private readonly CapacityService $capacity, private readonly ItemSlots $itemSlots) {}

    /**
     * New dates of the running and waiting courses when the student comes back on $from.
     *
     * @param  Collection<int, EnrollmentItem>  $items  every run of the enrolment by sequence, with course and slot
     * @return list<array{item: EnrollmentItem, starts_on: string, ends_on: string, moved: bool, waiting: bool}>
     */
    public function runs(Enrollment $e, Collection $items, string $from, bool $parallelProgram, ?WorkingCalendar $calendar = null): array
    {
        if ($calendar === null) {
            $calendar = WorkingCalendar::for($e->company_id, $e->branch_id);
            $this->ends = [];
        }
        $e->loadMissing('pacePlan');
        $parallel = $parallelProgram && $items->count() > 1;
        $cursor = null;
        $first = true;
        $out = [];
        $later = fn (?CarbonImmutable $a, CarbonImmutable $b) => $a === null || $b->gt($a) ? $b : $a;

        foreach ($items as $item) {
            if ($parallel) {
                [$cursor, $first] = [null, true];
            }
            [$start, $end] = [CarbonImmutable::parse($item->starts_on->toDateString()), CarbonImmutable::parse($item->ends_on->toDateString())];
            if (in_array($item->status, [S::Done, S::Skipped], true)) {
                $cursor = $later($cursor, $calendar->nextWorkingDay($end));

                continue;
            }
            $course = $this->course($item, $parallel);
            $waiting = self::waiting($item);
            if (! $waiting) {   // running: only a later end when a new holiday falls inside
                $newEnd = $end->toDateString() >= $from ? $this->end($e, $item, $course, $calendar, $start) : $end;
                $newStart = $start;
            } else {
                $newStart = $first ? $calendar->firstWorkingDayFrom(CarbonImmutable::parse($from)) : $cursor;
                if ($first && $cursor !== null && $newStart->lt($cursor)) {
                    throw new RuleViolation('shift_overlaps', __('The new start date overlaps the running course, which ends on :date.', ['date' => $calendar->previousWorkingDay($cursor)->format('d-M-Y')]));
                }
                $first = false;
                $newEnd = $this->end($e, $item, $course, $calendar, $newStart);
            }
            $out[] = ['item' => $item, 'starts_on' => $newStart->toDateString(), 'ends_on' => $newEnd->toDateString(),
                'moved' => ! $newStart->equalTo($start) || ! $newEnd->equalTo($end), 'waiting' => $waiting];
            $cursor = $calendar->nextWorkingDay($newEnd);
        }

        return $out;
    }

    /**
     * Why each enrolment cannot re-join on $from (null = it can). Every enrolment is judged on its own, as in the single preview.
     *
     * @param  Collection<int, Enrollment>  $enrolments
     * @param  Collection<string, Collection<int, EnrollmentItem>>  $items  by enrolment, with course and slot
     * @return array<string, array{reason: string, message: string}|null>
     */
    public function blocks(Collection $enrolments, Collection $items, string $from): array
    {
        (new \Illuminate\Database\Eloquent\Collection($enrolments->all()))->loadMissing('pacePlan');
        $modes = DB::table('programs')->whereIn('id', $enrolments->pluck('program_id')->unique())->pluck('course_mode', 'id');
        $calendars = $out = $plans = $this->ends = [];

        foreach ($enrolments as $e) {
            $mine = $items->get($e->id, collect());
            $out[$e->id] = null;
            if (! $mine->contains(fn (EnrollmentItem $i) => self::waiting($i))) {
                continue;
            }
            $calendars[$e->branch_id] ??= WorkingCalendar::for($e->company_id, $e->branch_id);
            try {
                $runs = $this->runs($e, $mine, $from, $modes->get($e->program_id) === 'parallel', $calendars[$e->branch_id]);
            } catch (RuleViolation $v) {
                $out[$e->id] = ['reason' => $v->reason, 'message' => $v->getMessage()];

                continue;
            }
            // same order as the real re-join: first the runs that move, then every waiting one
            $seated = array_filter($runs, fn ($r) => $r['item']->room_id !== null);
            $plans[$e->id] = [...array_filter($seated, fn ($r) => $r['moved']), ...array_filter($seated, fn ($r) => ! $r['moved'] && $r['waiting'])];
        }
        $plans = array_filter($plans);
        if ($plans === []) {
            return $out;
        }

        $flat = array_merge(...array_values($plans));
        [$min, $max] = [min(array_column($flat, 'starts_on')), max(array_column($flat, 'ends_on'))];
        $roomIds = array_values(array_unique(array_map(fn ($r) => $r['item']->room_id, $flat)));
        $rooms = Room::allBranches()->whereIn('id', $roomIds)->get()->keyBy('id');
        $live = $this->live($roomIds, $rooms, $min, $max);
        $busy = $this->busy($enrolments->whereIn('id', array_keys($plans)), $min, $max);
        $peaks = [];

        foreach ($enrolments as $e) {
            foreach ($plans[$e->id] ?? [] as $run) {
                $out[$e->id] = $this->refusal($e, $run, $rooms[$run['item']->room_id], $live[$run['item']->room_id] ?? [], $busy[$e->student_id] ?? [], $peaks);
                if ($out[$e->id] !== null) {
                    break;
                }
            }
        }

        return $out;
    }

    public static function waiting(EnrollmentItem $i): bool
    {
        return in_array($i->status, [S::Paused, S::Planned], true);
    }

    private function end(Enrollment $e, EnrollmentItem $item, Course $course, WorkingCalendar $calendar, CarbonImmutable $start): CarbonImmutable
    {
        $key = implode('|', [spl_object_id($calendar), $item->length_value, $item->length_unit?->value, $course->id, $course->hours_per_day ?? 'pace', $e->pace_plan_id, $start->toDateString()]);

        return $this->ends[$key] ??= $item->lastDay($e->pacePlan, $calendar, $start, $course);
    }

    /** The course with its share of the day in a parallel programme. A copy: eager loading shares one Course between many runs. */
    private function course(EnrollmentItem $item, bool $parallel): Course
    {
        if (! $parallel || $item->course->hours_per_day !== null || $item->slot === null) {
            return $item->course;
        }
        $course = clone $item->course;
        $course->hours_per_day = $item->slot_count * CapacityService::slotMinutes($item->slot) / 60;

        return $course;
    }

    /**
     * @param  array<string, mixed>  $run
     * @param  list<array{enrollment: string, from: string, to: string, hours: array<string, int>}>  $live
     * @param  list<array<string, mixed>>  $busy
     * @param  array<string, int>  $peaks  answers already worked out for the same room, hours and period
     * @return array{reason: string, message: string}|null
     */
    private function refusal(Enrollment $e, array $run, Room $room, array $live, array $busy, array &$peaks): ?array
    {
        $item = $run['item'];
        [$from, $to] = [$run['starts_on'], $run['ends_on']];
        try {
            $hours = $this->capacity->hours($room->branch_id, $item->slot_id, $item->slot_count, $item->slot_ids);
        } catch (RuleViolation $v) {
            return ['reason' => $v->reason, 'message' => $v->getMessage()];
        }

        $own = in_array($e->id, array_column($live, 'enrollment'), true) ? $e->id : '';
        $peak = $peaks[implode('|', [$room->id, $from, $to, $own, ...$hours])] ??= self::peak($live, $hours, $from, $to, $own);
        if ($room->capacity - $peak <= 0) {
            return ['reason' => 'seat_unavailable', 'message' => __(':room is full in the :slot slot between :from and :to (capacity :cap).', [
                'room' => $room->name, 'slot' => $this->capacity->branchSlots($room->branch_id)->firstWhere('id', $item->slot_id)?->label ?? '-',
                'from' => self::human($from), 'to' => self::human($to), 'cap' => $room->capacity])];
        }

        $wanted = $this->itemSlots->ranges($e->branch_id, $item);
        foreach ($busy as $b) {
            if ($b['enrollment'] === $e->id || $b['from'] > $to || $b['to'] < $from) {
                continue;
            }
            $hit = self::overlap($wanted, $b['ranges']);
            if ($hit !== null) {
                return ['reason' => 'student_time_clash', 'message' => __('This student already attends :course (:program) at :time from :from to :to. A student cannot be in two classes at once.', [
                    'course' => $b['course'], 'program' => $b['program'], 'time' => $hit[0].'-'.$hit[1], 'from' => self::human($b['from']), 'to' => self::human($b['to'])])];
            }
        }

        return null;
    }

    /** Live runs of the rooms. @param list<string> $roomIds @param Collection<string, Room> $rooms @return array<string, list<array<string, mixed>>> */
    private function live(array $roomIds, Collection $rooms, string $from, string $to): array
    {
        $out = [];
        $items = EnrollmentItem::query()->select(['id', 'enrollment_id', 'room_id', 'slot_id', 'slot_count', 'slot_ids', 'starts_on', 'ends_on'])
            ->whereIn('room_id', $roomIds)->occupying()->overlapping($from, $to)->get();
        foreach ($items as $i) {
            $out[$i->room_id][] = ['enrollment' => $i->enrollment_id, 'from' => $i->starts_on->toDateString(), 'to' => $i->ends_on->toDateString(),
                'hours' => array_flip($this->itemSlots->ids($rooms[$i->room_id]->branch_id, $i))];
        }

        return $out;
    }

    /** The students' live runs in any branch (StudentTimetable::clash for many). @param Collection<int, Enrollment> $enrolments @return array<string, list<array<string, mixed>>> */
    private function busy(Collection $enrolments, string $from, string $to): array
    {
        $open = Enrollment::allBranches()->whereIn('student_id', $enrolments->pluck('student_id')->unique())->whereIn('status', ['active', 'frozen'])
            ->with('program:id,name')->get(['id', 'student_id', 'branch_id', 'program_id'])->keyBy('id');
        $out = [];
        $items = EnrollmentItem::query()->whereIn('enrollment_id', $open->keys())->whereNotNull('slot_id')->occupying()->overlapping($from, $to)
            ->with('course:id,name')->orderBy('starts_on')->get();
        foreach ($items as $i) {
            $o = $open[$i->enrollment_id];
            $out[$o->student_id][] = ['enrollment' => $o->id, 'from' => $i->starts_on->toDateString(), 'to' => $i->ends_on->toDateString(),
                'ranges' => $this->itemSlots->ranges($o->branch_id, $i), 'course' => (string) $i->course?->name, 'program' => (string) $o->program?->name];
        }

        return $out;
    }

    /** Most seats taken on one day in any of the hours (CapacityService::taken in memory). */
    private static function peak(array $live, array $hours, string $from, string $to, string $own): int
    {
        $max = 0;
        foreach ($hours as $slot) {
            $events = [];
            foreach ($live as $l) {
                if ($l['enrollment'] === $own || ! isset($l['hours'][$slot]) || $l['from'] > $to || $l['to'] < $from) {
                    continue;
                }
                // a run counts from its first day; it ends after its last one, so on one day arrivals come before departures
                $events[] = max($from, $l['from']).'0';
                $events[] = min($to, $l['to']).'1';
            }
            sort($events);
            $now = 0;
            foreach ($events as $x) {
                $now += $x[-1] === '0' ? 1 : -1;
                $max = max($max, $now);
            }
        }

        return $max;
    }

    /** @param list<array{0: string, 1: string}> $mine @param list<array{0: string, 1: string}> $theirs @return array{0: string, 1: string}|null */
    public static function overlap(array $mine, array $theirs): ?array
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

    private static function human(string $date): string
    {
        return CarbonImmutable::parse($date)->format('d-M-Y');
    }
}
