<?php

namespace App\Models\Academic;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * regular (1 h/day), fast_track (2 h/day), crash (4 h/day) or custom.
 *
 * Table `pace_plans`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PacePlan extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'pace_plans';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'code',
        'name',
        'name_ur',
        'hours_per_day',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'hours_per_day' => 'decimal:1',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort');
    }
}
