<?php

namespace App\Services\Catalog;

use App\Enums\RoomKind;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Course;
use App\Models\Academic\Room;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Optional restriction "courses of category X may only be taught in these room kinds". A category without rows is unrestricted
 * (the default), so nothing changes until the institute sets a rule. Enrolment / scheduling code calls assertAllowed().
 */
class RoomRules
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    /** @return array<string, list<string>> category => allowed room kinds (only restricted categories) */
    public function all(): array
    {
        return DB::table('category_room_rules')->where('company_id', $this->company())->orderBy('room_kind')->get(['category', 'room_kind'])
            ->groupBy('category')->map(fn ($g) => $g->pluck('room_kind')->all())->all();
    }

    /** @return list<string>|null null = no restriction */
    public function allowedKinds(string $category): ?array
    {
        return $this->all()[$category] ?? null;
    }

    public function allows(string $category, string $roomKind): bool
    {
        $kinds = $this->allowedKinds($category);

        return $kinds === null || self::matches($kinds, RoomKind::tryFrom($roomKind));
    }

    /**
     * Why a course cannot be taught in a room, or null when it can: the course's own room kind first, then the category rule. Both
     * use the same kind compatibility (RoomKind::accepts).
     *
     * @param  array<string, list<string>>|null  $rules  all() when many pairs are checked
     * @return array{reason: string, message: string}|null
     */
    public function refusal(Course $course, Room $room, ?array $rules = null): ?array
    {
        if ($course->room_kind !== null && ! $course->room_kind->accepts($room->kind)) {
            return ['reason' => 'room_kind_mismatch', 'message' => __(':course needs a :kind; :room is a :actual. Pick another room.', [
                'course' => $course->name, 'kind' => $course->room_kind->label(), 'room' => $room->name, 'actual' => $room->kind?->label() ?? '-'])];
        }
        $kinds = $course->category === null ? null : (($rules ?? $this->all())[$course->category->value] ?? null);
        if ($kinds !== null && ! self::matches($kinds, $room->kind)) {
            return ['reason' => 'room_kind_not_allowed', 'message' => __('Courses of this category cannot use this kind of room. Allowed: :kinds.', ['kinds' => self::labels($kinds)])];
        }

        return null;
    }

    /** @param list<string> $kinds */
    private static function matches(array $kinds, ?RoomKind $room): bool
    {
        foreach ($kinds as $kind) {
            if (RoomKind::tryFrom($kind)?->accepts($room)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $kinds */
    private static function labels(array $kinds): string
    {
        return implode(', ', array_map(fn ($k) => RoomKind::tryFrom($k)?->label() ?? $k, $kinds));
    }

    public function assertAllowed(string $category, string $roomKind): void
    {
        if (! $this->allows($category, $roomKind)) {
            throw new RuleViolation('room_kind_not_allowed', __('Courses of this category cannot use this kind of room. Allowed: :kinds.', ['kinds' => self::labels($this->allowedKinds($category) ?? [])]));
        }
    }

    /** Replace the rules of the company. @param array<string, list<string>> $rules category => kinds ([] or missing = unrestricted) */
    public function replace(array $rules): void
    {
        DB::transaction(function () use ($rules) {
            DB::table('category_room_rules')->where('company_id', $this->company())->delete();
            $rows = [];
            foreach ($rules as $category => $kinds) {
                foreach (array_unique($kinds) as $kind) {
                    $rows[] = ['id' => (string) Str::uuid7(), 'company_id' => $this->company(), 'category' => $category, 'room_kind' => $kind, 'created_at' => now(), 'updated_at' => now()];
                }
            }
            DB::table('category_room_rules')->insert($rows);
        });
    }

    private function company(): string
    {
        return $this->tenant->companyId() ?? abort(403);
    }
}
