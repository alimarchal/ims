<?php

namespace App\Models\Lookup;

use App\Enums\LookupType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Generic code list row; `type` is App\Enums\LookupType.
 *
 * Table `lookups`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Lookup extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'lookups';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'type',
        'code',
        'label_en',
        'label_ur',
        'sort',
        'is_active',
        'is_required',
    ];

    protected function casts(): array
    {
        return [
            'type' => LookupType::class,
            'sort' => 'integer',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
            'is_required' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort')->orderBy('label_en');
    }

    public function scopeOfType(Builder $query, LookupType|string $type): Builder
    {
        return $query->where('type', $type instanceof LookupType ? $type->value : $type);
    }
}
