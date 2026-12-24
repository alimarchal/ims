<?php

namespace App\Models\Lifecycle;

use App\Models\Academic\Enrollment;
use App\Models\Branch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\BranchScope;
use App\Models\Student\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One student or enrolment status change (append-only: the database refuses UPDATE / DELETE).
 * enrollment_id NULL = student level (admitted, readmitted, graduated, status_changed); set = that enrolment's own history.
 *
 * Table `lifecycle_events`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class LifecycleEvent extends Model
{
    use BelongsToCompany, HasUuids;

    public const EVENTS = ['admitted', 'readmitted', 'status_changed', 'frozen', 'inactive', 'rejoined', 'completed', 'dropped', 'transferred', 'graduated', 'enrolled'];

    protected $table = 'lifecycle_events';

    public const UPDATED_AT = null;

    /** Mass-assignable whitelist; created_by and branch_id are set by the writer. */
    protected $fillable = ['student_id', 'enrollment_id', 'event', 'from_status', 'to_status', 'effective_on', 'reason', 'meta'];

    protected function casts(): array
    {
        return [
            'effective_on' => 'immutable_date',
            'meta' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class)->withTrashed(); // the student may have moved to another branch since
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
