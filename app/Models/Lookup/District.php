<?php

namespace App\Models\Lookup;

use App\Enums\DistrictRegion;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * District (AJK + main Pakistan districts); region groups them.
 *
 * Table `districts`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class District extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'districts';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'name',
        'name_ur',
        'region',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'region' => DistrictRegion::class,
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort')->orderBy('name');
    }
}
