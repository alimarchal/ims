<?php

namespace App\Models\Academic;

use App\Enums\BillingMode;
use App\Enums\CourseCategory;
use App\Enums\ProgramKind;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Fee\FeeRate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Diploma / short course / certificate made of an ordered list of courses.
 *
 * Table `programs`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Program extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'programs';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'code',
        'name',
        'name_ur',
        'kind',
        'duration_months',
        'category',
        'billing_mode',
        'course_mode',
        'nvqf_level',
        'note',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'kind' => ProgramKind::class,
            'duration_months' => 'integer',
            'category' => CourseCategory::class,
            'billing_mode' => BillingMode::class,
            'is_active' => 'boolean',
        ];
    }

    /** 'sequential' (default: one course at a time) or 'parallel'. */
    public function courseMode(): string
    {
        $v = $this->getAttribute('course_mode');

        return $v === 'parallel' ? 'parallel' : 'sequential';
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'program_courses')->using(ProgramCourse::class)
            ->withPivot(['id', 'company_id', 'sequence', 'elective_group_id', 'duration_value', 'duration_unit'])->withTimestamps()->orderByPivot('sequence');
    }

    public function programCourses(): HasMany
    {
        return $this->hasMany(ProgramCourse::class)->orderBy('sequence');
    }

    public function electiveGroups(): HasMany
    {
        return $this->hasMany(ProgramElectiveGroup::class)->orderBy('sort');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function feeRates(): HasMany
    {
        return $this->hasMany(FeeRate::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
