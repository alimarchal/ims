<?php

namespace App\Services\Enrollment;

use App\Exceptions\RuleViolation;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Room;
use App\Models\Academic\TimeSlot;
use App\Services\Calendar\WorkingCalendar;
use App\Support\Database\Sql;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Seats of a room in a time slot. A room holds at most `rooms.capacity` students at once; a course run (enrollment item)
 * occupies its room in its daily hours (the stored `slot_ids`: see ItemSlots) on every day of
 * [starts_on, ends_on] while it is planned or running.
 *
 * Methods take slotId + slotCount (consecutive hours) and an optional last argument $slotIds: the exact hours when they have a gap.
 *
 * "Taken" over a period is the PEAK number of simultaneous runs on any day of the period (a seat freed in the middle of the
 * period cannot be given to a run that needs the whole period), so the check is exact, not a sum.
 *
 *     $free = $capacity->freeSeats($roomId, $slotId, '2027-01-04', '2027-02-09');      // seats left for the whole period
 *     $capacity->assertAvailable($roomId, $slotId, $from, $to, slotCount: 2);          // inside a DB transaction: locks the room row
 *
 * Concurrency: assertAvailable() locks the room row (SELECT ... FOR UPDATE), so two receptionists booking the last seat of the
 * same room queue: the second sees the first's items once it commits and gets a RuleViolation('seat_unavailable').
 */
class CapacityService
{
    /** @var array<string, Collection<int, TimeSlot>> branch => ordered active slots */
    private array $slots = [];

    /** @var array<string, Room> */
    private array $rooms = [];

    public function __construct(private readonly ItemSlots $itemSlots) {}

    /** Active slots of a branch in teaching order: by start time (`sort` is 0 for slots added on screen, so it never decides). @return Collection<int, TimeSlot> */
    public function branchSlots(string $branchId): Collection
    {
        return $this->slots[$branchId] ??= TimeSlot::allBranches()->where('branch_id', $branchId)->where('is_active', true)
            ->orderBy('starts_at')->get()->values();
    }

    /** Minutes of one slot. */
    public static function slotMinutes(TimeSlot $slot): int
    {
        [$sh, $sm] = array_map('intval', explode(':', (string) $slot->starts_at));
        [$eh, $em] = array_map('intval', explode(':', (string) $slot->ends_at));

        return max(1, ($eh * 60 + $em) - ($sh * 60 + $sm));
    }

    /** Consecutive slots a pace needs per day when it starts in $slot: ceil(hours_per_day * 60 / slot minutes). */
    public function slotCountFor(PacePlan $pace, TimeSlot $slot): int
    {
        return $this->slotCountForHours((float) $pace->hours_per_day, $slot);
    }

    /** Consecutive slots for a daily class length (a course with its own fixed hours per day). */
    public function slotCountForHours(float $hoursPerDay, TimeSlot $slot): int
    {
        return max(1, (int) ceil(($hoursPerDay * 60) / self::slotMinutes($slot)));
    }

    /**
     * Ids of the $slotCount consecutive slots starting at $slotId (branch order).
     *
     * @return list<string>
     */
    public function coveredSlotIds(string $branchId, string $slotId, int $slotCount = 1): array
    {
        $slots = $this->branchSlots($branchId);
        $index = $slots->search(fn (TimeSlot $s) => $s->id === $slotId);

        if ($index === false) {
            throw new RuleViolation('slot_invalid', __('The chosen time slot is not an active slot of this branch.'));
        }

        $covered = $slots->slice($index, max(1, $slotCount))->pluck('id')->values()->all();

        if (count($covered) < $slotCount) {
            throw new RuleViolation('slot_range_invalid', __('This pace needs :n consecutive time slots, but the day ends before that. Pick an earlier slot.', ['n' => $slotCount]));
        }

        return $covered;
    }

    /**
     * Slot ids of a run to be booked: the exact chosen hours, or $slotCount consecutive ones. Strict: every slot must be an active
     * slot of the branch.
     *
     * @param  list<string>|null  $slotIds
     * @return list<string>
     */
    public function hours(string $branchId, string $slotId, int $slotCount = 1, ?array $slotIds = null): array
    {
        return $slotIds === null ? $this->coveredSlotIds($branchId, $slotId, $slotCount) : $this->sorted($branchId, $slotIds);
    }

    /**
     * Chosen slots in teaching order; refuses unknown, inactive or repeated ones.
     *
     * @param  list<string>  $slotIds
     * @return list<string>
     */
    public function sorted(string $branchId, array $slotIds): array
    {
        $sorted = $this->branchSlots($branchId)->pluck('id')->filter(fn (string $id) => in_array($id, $slotIds, true))->values()->all();
        if ($slotIds === [] || count($sorted) !== count($slotIds)) {
            throw new RuleViolation('slot_invalid', __('The chosen time slot is not an active slot of this branch.'));
        }

        return $sorted;
    }

    /**
     * The first $n hours of a day plan that starts with the chosen hours. A course that needs more hours than were chosen goes on
     * with the next slots after the last chosen one.
     *
     * @param  list<string>  $chosen  in teaching order
     * @return list<string>
     */
    public function extend(string $branchId, array $chosen, int $n): array
    {
        if ($n <= count($chosen)) {
            return array_slice($chosen, 0, $n);
        }
        $more = $this->coveredSlotIds($branchId, end($chosen), $n - count($chosen) + 1);

        return [...$chosen, ...array_slice($more, 1)];
    }

    /**
     * Peak seats taken per slot of the room over [from, to] (inclusive).
     *
     * @param  list<string>  $slotIds
     * @return array<string, int> slot id => peak runs on any single day
     */
    public function taken(string $roomId, array $slotIds, CarbonInterface|string $from, CarbonInterface|string $to, ?string $excludeEnrollmentId = null): array
    {
        $room = $this->room($roomId);
        [$from, $to] = [self::d($from), self::d($to)];

        // one GiST probe (enrollment_items_capacity_idx): live runs in this room overlapping the period
        $items = EnrollmentItem::query()
            ->select(['id', 'enrollment_id', 'slot_id', 'slot_count', 'slot_ids', 'starts_on', 'ends_on'])
            ->where('room_id', $roomId)
            ->occupying()
            ->overlapping($from, $to)
            ->when($excludeEnrollmentId, fn ($q) => $q->where('enrollment_id', '<>', $excludeEnrollmentId))
            ->get();
        $hours = $items->mapWithKeys(fn (EnrollmentItem $i) => [$i->id => $this->itemSlots->ids($room->branch_id, $i)])->all();

        $result = [];

        foreach ($slotIds as $slotId) {
            $events = [];

            foreach ($items as $item) {
                if (! in_array($slotId, $hours[$item->id], true)) {
                    continue;
                }

                $a = max($from, $item->starts_on->toDateString());
                $b = min($to, $item->ends_on->toDateString());
                $events[] = [$a, 1];
                $events[] = [CarbonImmutable::parse($b)->addDay()->toDateString(), -1];
            }

            // sweep: ends sort before starts on the same day (an item ending yesterday frees its seat today)
            usort($events, fn ($x, $y) => [$x[0], $x[1]] <=> [$y[0], $y[1]]);
            $now = $peak = 0;

            foreach ($events as [, $delta]) {
                $now += $delta;
                $peak = max($peak, $now);
            }

            $result[$slotId] = $peak;
        }

        return $result;
    }

    /** Seats free for the WHOLE period in every covered slot (0 = full). */
    public function freeSeats(string $roomId, string $slotId, CarbonInterface|string $from, CarbonInterface|string $to, int $slotCount = 1, ?string $excludeEnrollmentId = null, ?array $slotIds = null): int
    {
        $room = $this->room($roomId);
        $covered = $this->hours($room->branch_id, $slotId, $slotCount, $slotIds);
        $taken = $this->taken($roomId, $covered, $from, $to, $excludeEnrollmentId);

        return max(0, $room->capacity - (int) max($taken ?: [0]));
    }

    /**
     * Refuse when no seat is free; call INSIDE the transaction that writes the items (locks the room row first).
     *
     * @param  array<string, mixed>  $context  extra info for the refusal (course name ...)
     */
    public function assertAvailable(string $roomId, string $slotId, CarbonInterface|string $from, CarbonInterface|string $to, int $slotCount = 1, ?string $excludeEnrollmentId = null, array $context = [], ?array $slotIds = null): void
    {
        $this->lockRoom($roomId);

        if ($this->freeSeats($roomId, $slotId, $from, $to, $slotCount, $excludeEnrollmentId, $slotIds) > 0) {
            return;
        }

        $room = $this->room($roomId);
        $suggestion = $this->suggest($room->branch_id, $roomId, $slotId, $from, $to, $slotCount, $excludeEnrollmentId, $slotIds);

        throw new RuleViolation('seat_unavailable', $this->fullMessage($room, $slotId, $from, $to, $suggestion), $context + [
            'room_id' => $roomId, 'slot_id' => $slotId, 'from' => self::d($from), 'to' => self::d($to), 'capacity' => $room->capacity,
            'suggestion' => $suggestion,
        ]);
    }

    /** Lock the room row so concurrent bookings of this room serialize (must run inside a transaction). */
    public function lockRoom(string $roomId): void
    {
        Room::allBranches()->whereKey($roomId)->lockForUpdate()->first(['id']);
    }

    /** Lock every room of the branch in one fixed order: a plan may use more than one room, and a fixed order cannot deadlock. */
    public function lockRooms(string $branchId): void
    {
        if (Room::allBranches()->where('branch_id', $branchId)->orderBy('id')->lockForUpdate()->get(['id'])->isEmpty()) {
            Sql::lock('rooms:'.$branchId);
        }
    }

    /**
     * Free seats of every active room x slot of a branch for a period (the wizard's seat map). One query per room. `free` is about
     * that single hour; `bookable` says whether $slotCount consecutive hours starting here all have a seat.
     *
     * @return list<array{room_id: string, room: string, capacity: int, slots: list<array{slot_id: string, label: string, starts_at: string, ends_at: string, taken: int, free: int, bookable: bool}>}>
     */
    public function seatMap(string $branchId, CarbonInterface|string $from, CarbonInterface|string $to, int $slotCount = 1, ?string $excludeEnrollmentId = null): array
    {
        $slots = $this->branchSlots($branchId);
        $rooms = Room::allBranches()->where('branch_id', $branchId)->where('is_active', true)->orderBy('name')->get();
        $out = [];

        foreach ($rooms as $room) {
            $this->rooms[$room->id] = $room;
            $taken = $this->taken($room->id, $slots->pluck('id')->all(), $from, $to, $excludeEnrollmentId);
            $row = ['room_id' => $room->id, 'room' => $room->name, 'capacity' => (int) $room->capacity, 'slots' => []];

            foreach ($slots->values() as $i => $slot) {
                // a run needing N slots fits when the N slots from here exist and all have a seat
                $window = $slots->slice($i, $slotCount);
                $minFree = $window->count() < $slotCount ? 0 : $window->min(fn ($s) => $room->capacity - ($taken[$s->id] ?? 0));
                $row['slots'][] = [
                    'slot_id' => $slot->id, 'label' => $slot->label,
                    'starts_at' => substr((string) $slot->starts_at, 0, 5), 'ends_at' => substr((string) $slot->ends_at, 0, 5),
                    'taken' => (int) ($taken[$slot->id] ?? 0), 'free' => max(0, (int) $room->capacity - (int) ($taken[$slot->id] ?? 0)), 'bookable' => $minFree > 0,
                ];
            }

            $out[] = $row;
        }

        return $out;
    }

    /**
     * Nearest alternative for a run of [from, to]: another slot of the same room (closest in time), then another room in the
     * same slot, then the same room+slot on a later start date (period shifted by working days, up to ~3 months).
     * Kind 'slot' means $slotCount consecutive slots from slot_id; 'room' and 'date' keep the wanted hours. $suitableRooms limits step 2.
     *
     * @param  list<string>|null  $slotIds
     * @param  list<string>|null  $suitableRooms
     * @return array{room_id: string, room: string, slot_id: string, slot: string, starts_on: string, ends_on: string, free: int, kind: string}|null
     */
    public function suggest(string $branchId, string $roomId, string $slotId, CarbonInterface|string $from, CarbonInterface|string $to, int $slotCount = 1, ?string $excludeEnrollmentId = null, ?array $slotIds = null, ?array $suitableRooms = null): ?array
    {
        $slots = $this->branchSlots($branchId)->values();
        $index = (int) $slots->search(fn ($s) => $s->id === $slotId);
        $room = $this->room($roomId);
        [$from, $to] = [self::d($from), self::d($to)];

        $pack = fn (Room $r, TimeSlot $s, string $a, string $b, int $free, string $kind) => [
            'room_id' => $r->id, 'room' => $r->name, 'slot_id' => $s->id, 'slot' => $s->label.' ('.substr((string) $s->starts_at, 0, 5).')',
            'starts_on' => $a, 'ends_on' => $b, 'free' => $free, 'kind' => $kind,
        ];

        // 1. same room, other slots ordered by distance from the wanted one
        $others = $slots->keys()->reject(fn ($i) => $i === $index)->sortBy(fn ($i) => [abs($i - $index), $i])->values();
        foreach ($others as $i) {
            if ($i + $slotCount > $slots->count()) {
                continue;
            }
            $free = $this->freeSeats($roomId, $slots[$i]->id, $from, $to, $slotCount, $excludeEnrollmentId);
            if ($free > 0) {
                return $pack($room, $slots[$i], $from, $to, $free, 'slot');
            }
        }

        // 2. other rooms, same slot
        $rooms = Room::allBranches()->where('branch_id', $branchId)->where('is_active', true)->whereKeyNot($roomId)
            ->when($suitableRooms !== null, fn ($q) => $q->whereIn('id', $suitableRooms))->orderByDesc('capacity')->get();
        foreach ($rooms as $other) {
            $this->rooms[$other->id] = $other;
            $free = $this->freeSeats($other->id, $slotId, $from, $to, $slotCount, $excludeEnrollmentId, $slotIds);
            if ($free > 0) {
                return $pack($other, $slots[$index], $from, $to, $free, 'room');
            }
        }

        // 3. same room + slot, later start (keep the run length in working days)
        $calendar = WorkingCalendar::for($room->company_id, $branchId);
        $length = max(1, $calendar->workingDaysBetween($from, $to));
        $start = CarbonImmutable::parse($from);

        for ($step = 0; $step < 66; $step++) {
            $start = $calendar->nextWorkingDay($start);
            $end = $calendar->runEnd($start, $length);
            $free = $this->freeSeats($roomId, $slotId, $start, $end, $slotCount, $excludeEnrollmentId, $slotIds);
            if ($free > 0) {
                return $pack($room, $slots[$index], $start->toDateString(), $end->toDateString(), $free, 'date');
            }
        }

        return null;
    }

    private function fullMessage(Room $room, string $slotId, string|CarbonInterface $from, string|CarbonInterface $to, ?array $suggestion): string
    {
        $slot = $this->branchSlots($room->branch_id)->firstWhere('id', $slotId);
        $base = __(':room is full in the :slot slot between :from and :to (capacity :cap).', [
            'room' => $room->name, 'slot' => $slot?->label ?? '-', 'from' => self::human($from), 'to' => self::human($to), 'cap' => $room->capacity,
        ]);

        if ($suggestion === null) {
            return $base.' '.__('No free seat was found in the next three months: add a room or a time slot.');
        }

        return $base.' '.match ($suggestion['kind']) {
            'slot' => __('Nearest free slot: :slot in :room (free seats: :n).', ['slot' => $suggestion['slot'], 'room' => $suggestion['room'], 'n' => $suggestion['free']]),
            'room' => __('Free in :room at the same time (free seats: :n).', ['room' => $suggestion['room'], 'n' => $suggestion['free']]),
            default => __('Next free start date in this room and slot: :date.', ['date' => self::human($suggestion['starts_on'])]),
        };
    }

    private function room(string $roomId): Room
    {
        return $this->rooms[$roomId] ??= Room::allBranches()->findOrFail($roomId);
    }

    private static function d(CarbonInterface|string $date): string
    {
        return $date instanceof CarbonInterface ? $date->toDateString() : CarbonImmutable::parse($date)->toDateString();
    }

    private static function human(CarbonInterface|string $date): string
    {
        return CarbonImmutable::parse(self::d($date))->format('d-M-Y');
    }
}
