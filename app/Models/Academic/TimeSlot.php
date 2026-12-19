<?php

namespace App\Models\Academic;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Teaching slot of a branch (active slots never overlap: DB exclusion constraint).
 *
 * Table `time_slots`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class TimeSlot extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'time_slots';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'label',
        'starts_at',
        'ends_at',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function enrollmentItems(): HasMany
    {
        return $this->hasMany(EnrollmentItem::class, 'slot_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('starts_at');
    }
}
