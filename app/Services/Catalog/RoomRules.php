<?php

namespace App\Services\Catalog;

use App\Exceptions\RuleViolation;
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

        return $kinds === null || in_array($roomKind, $kinds, true);
    }

    public function assertAllowed(string $category, string $roomKind): void
    {
        if (! $this->allows($category, $roomKind)) {
            throw new RuleViolation('room_kind_not_allowed', __('Courses of this category cannot use this kind of room. Allowed: :kinds.', ['kinds' => implode(', ', $this->allowedKinds($category) ?? [])]));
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
