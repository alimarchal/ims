<?php

namespace App\Services\Lifecycle;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Course;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\Room;
use App\Models\User;
use App\Services\Catalog\RoomRules;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ItemSlots;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Another room and other hours for a student who comes back (the old seat may be taken). Same rules as a new enrolment
 * (ScheduleGenerator): exactly as many hours as the pace needs, active slots and an active room of the branch, room rules per course
 * (a course the room does not suit goes to a suitable room at the same hours), parallel courses share the hours in programme order.
 * Seats and the student's own classes are checked by LifecycleService::rebook() on the new dates; here only the teacher check is added.
 * Fees never change: the price was agreed at enrolment and does not depend on the seat.
 */
final class RejoinSeat
{
    public function __construct(
        private readonly CapacityService $capacity,
        private readonly RoomRules $rules,
        private readonly ItemSlots $itemSlots,
        private readonly RejoinForecast $forecast,
    ) {}

    /** Class hours a day the student's pace needs. */
    public function need(Enrollment $e): int
    {
        $e->loadMissing('pacePlan');
        $first = $this->capacity->branchSlots($e->branch_id)->first();

        return $first === null ? 1 : $this->capacity->slotCountFor($e->pacePlan, $first);
    }

    /**
     * Rooms x hours for the picker, in the shape of the enrolment's seat map, plus the seat the student had.
     *
     * @param  Collection<int, EnrollmentItem>  $items  every run by sequence
     * @return array<string, mixed>|null null when nothing is left to book
     */
    public function map(Enrollment $e, Collection $items, string $from): ?array
    {
        $waiting = $items->filter(fn (EnrollmentItem $i) => RejoinForecast::waiting($i));
        if ($waiting->isEmpty()) {
            return null;
        }
        $runs = array_filter($this->forecast->runs($e, $items, $from, $this->parallel($e)), fn ($r) => $r['waiting']);
        [$start, $end, $need] = [min(array_column($runs, 'starts_on')), max(array_column($runs, 'ends_on')), $this->need($e)];
        $courses = $waiting->pluck('course')->unique('id');
        $rooms = Room::allBranches()->where('branch_id', $e->branch_id)->get()->keyBy('id');
        $all = $this->rules->all();
        $seat = $waiting->first(fn (EnrollmentItem $i) => $i->room_id !== null);

        return [
            'from' => $start, 'to' => $end, 'slot_count' => $need,
            'current' => $seat === null ? null : ['room_id' => $seat->room_id, 'slot_ids' => $this->itemSlots->ids($e->branch_id, $seat)],
            'rooms' => array_map(function (array $row) use ($rooms, $courses, $all) {
                $room = $rooms[$row['room_id']];
                $refused = $courses->mapWithKeys(fn (Course $c) => [$c->name => $this->rules->refusal($c, $room, $all)])->filter();
                $none = $refused->count() === $courses->count();

                return $row + ['kind' => $room->kind?->value, 'suitable' => ! $none, 'reason' => $none ? $refused->first()['reason'] : null,
                    'needs' => $none ? $courses->pluck('room_kind')->filter()->map(fn ($k) => $k->value)->unique()->values()->all() : [],
                    'elsewhere' => $none ? [] : $refused->keys()->all()];
            }, $this->capacity->seatMap($e->branch_id, $start, $end, $need, $e->id)),
        ];
    }

    /**
     * Put the waiting runs in the chosen room and hours. Call inside the re-join transaction, before the dates move: it locks every
     * room of the branch first, in the same order as an enrolment, so two people cannot take the same last seat.
     *
     * @param  list<string>  $slotIds
     * @return list<string> ids of the runs whose room or hours changed
     */
    public function assign(Enrollment $e, string $roomId, array $slotIds, string $from): array
    {
        $this->capacity->lockRooms($e->branch_id);
        $room = Room::allBranches()->where('branch_id', $e->branch_id)->where('is_active', true)->find($roomId)
            ?? throw new RuleViolation('room_invalid', __('This room is not an active room of the branch. Pick another room.'));
        $chosen = $this->capacity->sorted($e->branch_id, $slotIds);
        if (count($chosen) !== $need = $this->need($e)) {
            throw new RuleViolation('slot_count_invalid', __('The :pace pace needs exactly :n class hours a day; :got chosen.', ['pace' => $e->pacePlan->name, 'n' => $need, 'got' => count($chosen)]));
        }

        $items = EnrollmentItem::query()->with(['course', 'slot'])->where('enrollment_id', $e->id)->orderBy('sequence')->get();
        $slots = $this->capacity->branchSlots($e->branch_id)->keyBy('id');
        $parallel = $this->parallel($e) && $items->count() > 1;
        $share = max(1, intdiv($need, max(1, $items->count())));
        $offset = 0;
        $before = [];

        foreach ($items->filter(fn (EnrollmentItem $i) => RejoinForecast::waiting($i)) as $item) {
            $before[$item->id] = [$item->room_id, $item->room_id === null ? [] : $this->itemSlots->ids($e->branch_id, $item)];
            $count = $parallel && $item->course->hours_per_day === null ? $share
                : $this->capacity->slotCountForHours($item->course->dailyHours($e->pacePlan), $slots[$chosen[0]]);
            $ids = array_slice($this->capacity->extend($e->branch_id, $chosen, $offset + $count), $offset);
            $offset += $parallel ? $count : 0;
            $item->forceFill(ItemSlots::columns($ids))->setRelation('slot', $slots[$ids[0]]);
        }

        $all = $this->rules->all();
        $refused = $items->whereIn('id', array_keys($before))->mapWithKeys(fn (EnrollmentItem $i) => [$i->id => $this->rules->refusal($i->course, $room, $all)]);
        if ($refused->isNotEmpty() && $refused->every(fn ($r) => $r !== null)) {
            throw new RuleViolation($refused->first()['reason'], $refused->first()['message']);
        }

        $used = [];
        $changed = [];
        foreach ($this->forecast->runs($e, $items, $from, $this->parallel($e)) as $run) {
            $item = $run['item'];
            if (! isset($before[$item->id])) {
                continue;
            }
            $place = $refused[$item->id] === null ? $room : $this->elsewhere($e, $run, $used, $all)
                ?? throw new RuleViolation($refused[$item->id]['reason'], $refused[$item->id]['message'].' '.__('No other suitable room has a free seat at these hours.'));
            $used[] = $place->id;
            $item->forceFill(['room_id' => $place->id])->save();
            if ([$item->room_id, $item->slot_ids] !== $before[$item->id]) {
                $changed[] = $item->id;
            }
        }

        return $changed;
    }

    /** The lead teacher stays with the course, so he must not teach in another room at the new hours. The same class (room and hour) is no clash. */
    public function assertTeacherFree(Enrollment $e, EnrollmentItem $item): void
    {
        $teacher = $item->teacher_id ?? $e->teacher_id;
        if ($teacher === null) {
            return;
        }
        $others = EnrollmentItem::query()->with('course:id,name')
            ->whereIn('id', DB::table('enrollment_item_teacher_links')->select('enrollment_item_id')->where('company_id', $e->company_id)->where('teacher_id', $teacher)->where('is_lead', true))
            ->where('enrollment_id', '<>', $e->id)->whereNotNull('room_id')->where('room_id', '<>', $item->room_id)
            ->occupying()->overlapping($item->starts_on->toDateString(), $item->ends_on->toDateString())->orderBy('starts_on')->get();
        $branches = Enrollment::allBranches()->whereIn('id', $others->pluck('enrollment_id')->unique())->pluck('branch_id', 'id');
        $wanted = $this->itemSlots->ranges($e->branch_id, $item);

        foreach ($others as $other) {
            $hit = RejoinForecast::overlap($wanted, $this->itemSlots->ranges($branches[$other->enrollment_id], $other));
            if ($hit !== null) {
                throw new RuleViolation('teacher_time_clash', __(':teacher already teaches :course in :room at :time (:from to :to). Pick another hour.', [
                    'teacher' => (string) User::query()->whereKey($teacher)->value('name'), 'course' => (string) $other->course?->name,
                    'room' => (string) Room::allBranches()->whereKey($other->room_id)->value('name'), 'time' => $hit[0].'-'.$hit[1],
                    'from' => CarbonImmutable::parse($other->starts_on)->format('d-M-Y'), 'to' => CarbonImmutable::parse($other->ends_on)->format('d-M-Y')]));
            }
        }
    }

    /** As ScheduleGenerator::placeElsewhere: a room already used comes first, then the exact kind, then the most free seats. */
    private function elsewhere(Enrollment $e, array $run, array $used, array $rules): ?Room
    {
        $item = $run['item'];

        return Room::allBranches()->where('branch_id', $e->branch_id)->where('is_active', true)->get()
            ->filter(fn (Room $r) => $this->rules->refusal($item->course, $r, $rules) === null)
            ->map(fn (Room $r) => [$r, $this->capacity->freeSeats($r->id, $item->slot_id, $run['starts_on'], $run['ends_on'], $item->slot_count, $e->id, $item->slot_ids)])
            ->filter(fn ($x) => $x[1] > 0)
            ->sortBy(fn ($x) => [in_array($x[0]->id, $used, true) ? 0 : 1, $x[0]->kind === $item->course->room_kind ? 0 : 1, -$x[1], $x[0]->name])
            ->first()[0] ?? null;
    }

    private function parallel(Enrollment $e): bool
    {
        return DB::table('programs')->where('id', $e->program_id)->value('course_mode') === 'parallel';
    }
}
