<?php

namespace App\Services\Enrollment;

use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\TimeSlot;
use App\Support\Database\Sql;
use Illuminate\Support\Collection;

/**
 * The daily hours of a course run: the ONLY place that knows how enrollment_items stores them.
 *
 *  - slot_ids: exactly these slots, in teaching order; slot_id is the first, slot_count their number. EVERY run with a seat stores
 *    the list, so adding, removing or re-timing slots of the branch never moves or shortens a booked run.
 *  - slot_ids NULL: only a raw row written without the list: `slot_count` consecutive slots from `slot_id` by start time.
 * SQL that needs "does this run cover that slot" uses covers().
 *
 * Everything here is lenient (reports, timetables, PDFs): a slot switched off after the booking keeps its clock time, and a run
 * that no longer fits the day falls back to the slots that are left. Booking itself is strict: CapacityService::hours().
 *
 *     $slots->ids($branchId, $item);        // ['uuid of 09:00', 'uuid of 12:00']
 *     $slots->label($branchId, $item);      // "09:00-10:00, 12:00-13:00" (adjacent hours are merged: "09:00-11:00")
 */
class ItemSlots
{
    /** @var array<string, Collection<string, TimeSlot>> branch => every slot (also inactive) in teaching order, keyed by id */
    private array $all = [];

    /**
     * Slot ids of a run.
     *
     * @param  EnrollmentItem|object  $item  anything with slot_id, slot_count, slot_ids (a model or a raw query row)
     * @return list<string>
     */
    public function ids(string $branchId, object $item): array
    {
        if ($item->slot_id === null) {
            return [];
        }
        $chosen = self::decode($item->slot_ids ?? null);
        if ($chosen !== null) {
            return $chosen;
        }

        $active = $this->slots($branchId)->filter(fn (TimeSlot $s) => $s->is_active || $s->id === $item->slot_id)->keys();
        $index = $active->search($item->slot_id);

        return $index === false ? [$item->slot_id] : $active->slice($index, max(1, (int) $item->slot_count))->values()->all();
    }

    /** The slots themselves, in teaching order. @return Collection<int, TimeSlot> */
    public function of(string $branchId, object $item): Collection
    {
        $all = $this->slots($branchId);

        return collect($this->ids($branchId, $item))->map(fn (string $id) => $all->get($id))->filter()->values();
    }

    /** Clock ranges, adjacent slots merged. @return list<array{0: string, 1: string}> "HH:MM" pairs */
    public function ranges(string $branchId, object $item): array
    {
        return self::merge($this->of($branchId, $item));
    }

    public function label(string $branchId, object $item): ?string
    {
        $ranges = $this->ranges($branchId, $item);

        return $ranges === [] ? null : implode(', ', array_map(fn ($r) => $r[0].'-'.$r[1], $ranges));
    }

    /**
     * Column values of a run booked in these slots.
     *
     * @param  list<string>  $ids  in teaching order
     * @return array{slot_id: string, slot_count: int, slot_ids: list<string>}
     */
    public static function columns(array $ids): array
    {
        return ['slot_id' => $ids[0], 'slot_count' => count($ids), 'slot_ids' => $ids];
    }

    /**
     * SQL condition "run $item covers slot $slot" for joins and filters. Joining time_slots with it gives one row per hour of the
     * run, so count students with DISTINCT.
     *
     * @param  string  $item  alias of enrollment_items (needs slot_id, slot_ids)
     * @param  string  $slotId  SQL of the slot id: a column, or `?` for one binding
     */
    public static function covers(string $item = 'ei', string $slotId = 'ts.id'): string
    {
        return Sql::pick("coalesce({$item}.slot_ids, jsonb_build_array({$item}.slot_id)) @> to_jsonb({$slotId}::text)",
            "JSON_CONTAINS(coalesce({$item}.slot_ids, JSON_ARRAY({$item}.slot_id)), JSON_QUOTE({$slotId}))");
    }

    /** @param iterable<TimeSlot> $slots in teaching order @return list<array{0: string, 1: string}> */
    public static function merge(iterable $slots): array
    {
        $out = [];
        foreach ($slots as $slot) {
            [$from, $to] = [substr((string) $slot->starts_at, 0, 5), substr((string) $slot->ends_at, 0, 5)];
            if ($out !== [] && $out[array_key_last($out)][1] === $from) {
                $out[array_key_last($out)][1] = $to;
            } else {
                $out[] = [$from, $to];
            }
        }

        return $out;
    }

    /** jsonb column as a list (a model gives an array, a raw row a JSON string). @return list<string>|null */
    public static function decode(mixed $raw): ?array
    {
        $list = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($list) && $list !== [] ? array_values(array_map('strval', $list)) : null;
    }

    /** The branch comes from the run's own enrolment, so jobs without a tenant in context may read it too. @return Collection<string, TimeSlot> */
    private function slots(string $branchId): Collection
    {
        return $this->all[$branchId] ??= TimeSlot::withoutGlobalScopes()->where('branch_id', $branchId)
            ->orderBy('starts_at')->get()->keyBy('id');
    }
}
