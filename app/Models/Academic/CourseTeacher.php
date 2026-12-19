<?php

namespace App\Models\Academic;

use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Default teacher of a course (sort 1 = lead), proposed by the enrolment wizard for every new run of the course.
 *
 * Table `course_teachers`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class CourseTeacher extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'course_teachers';

    protected $fillable = ['course_id', 'teacher_id', 'role', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer', 'teacher_id' => 'integer'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}
