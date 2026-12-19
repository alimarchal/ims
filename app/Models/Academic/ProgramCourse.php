<?php

namespace App\Models\Academic;

use App\Enums\DurationUnit;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Ordered membership of a course in a program (sequence unique per program, deferrable).
 *
 * Table `program_courses`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class ProgramCourse extends Pivot
{
    use BelongsToCompany, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'program_courses';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'program_id',
        'course_id',
        'sequence',
        'elective_group_id',
        'duration_value',
        'duration_unit',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'duration_value' => 'integer',
            'duration_unit' => DurationUnit::class,
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function electiveGroup(): BelongsTo
    {
        return $this->belongsTo(ProgramElectiveGroup::class, 'elective_group_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
