<?php

namespace App\Models\Academic;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Fee\FeeRate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A single subject (credit_hours = contact hours of one run).
 *
 * Table `courses`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Course extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'courses';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'code',
        'name',
        'name_ur',
        'credit_hours',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'credit_hours' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'program_courses')->using(ProgramCourse::class)
            ->withPivot(['id', 'company_id', 'sequence'])->withTimestamps();
    }

    public function feeRates(): HasMany
    {
        return $this->hasMany(FeeRate::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Working days one run takes at the given pace: ceil(credit_hours / hours_per_day). */
    public function runDays(PacePlan $pace): int
    {
        return (int) ceil($this->credit_hours / (float) $pace->hours_per_day);
    }
}
