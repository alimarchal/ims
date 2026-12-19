<?php

namespace App\Models\Academic;

use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Co-teacher of one course run (e.g. "Practical"); the lead teacher stays enrollment_items.teacher_id. A trigger refuses a
 * co-teacher row that repeats the lead. Read every teacher of a run through the view `enrollment_item_teacher_links`.
 *
 * Table `enrollment_item_teachers`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class EnrollmentItemTeacher extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'enrollment_item_teachers';

    protected $fillable = ['enrollment_item_id', 'teacher_id', 'role'];

    protected function casts(): array
    {
        return ['teacher_id' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(EnrollmentItem::class, 'enrollment_item_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}
