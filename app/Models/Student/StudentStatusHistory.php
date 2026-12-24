<?php

namespace App\Models\Student;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Lookup\StudentStatus;
use App\Models\Scopes\BranchScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only status change log (the database rejects UPDATE/DELETE).
 *
 * Table `student_status_history`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class StudentStatusHistory extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'student_status_history';

    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'student_id',
        'status_id',
        'changed_at',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'changed_at' => 'immutable_datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class)->withTrashed(); // the student may have moved to another branch since
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(StudentStatus::class, 'status_id');
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
