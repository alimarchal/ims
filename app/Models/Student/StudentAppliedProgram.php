<?php

namespace App\Models\Student;

use App\Models\Academic\Program;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Legacy "Applied for": a programme ticked on the admission form (interest; independent of enrolments).
 *
 * Table `student_applied_programs`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class StudentAppliedProgram extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'student_applied_programs';

    protected $fillable = ['student_id', 'program_id'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }
}
