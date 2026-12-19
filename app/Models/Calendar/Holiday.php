<?php

namespace App\Models\Calendar;

use App\Enums\HolidayKind;
use App\Models\Branch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Closed day for the company (branch_id NULL) or one branch. kind religious = moon-sighting estimate, editable.
 *
 * Table `holidays`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Holiday extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'holidays';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'branch_id',
        'date',
        'name',
        'name_ur',
        'kind',
        'is_closed',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'kind' => HolidayKind::class,
            'is_closed' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** Company-wide rows plus the rows of one branch. */
    public function scopeForBranch(Builder $query, ?string $branchId): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('branch_id')->when($branchId, fn ($q) => $q->orWhere('branch_id', $branchId)));
    }
}
