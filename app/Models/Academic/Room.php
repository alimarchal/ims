<?php

namespace App\Models\Academic;

use App\Enums\RoomKind;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lab or classroom of a branch with a seat capacity.
 *
 * Table `rooms`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Room extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'rooms';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'name',
        'kind',
        'capacity',
        'equipment_notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'kind' => RoomKind::class,
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function enrollmentItems(): HasMany
    {
        return $this->hasMany(EnrollmentItem::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
