<?php

namespace App\Models\Student;

use App\Models\Branch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\BranchScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Move of a student's home branch (effective date, reason, approval).
 *
 * Table `student_transfers`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class StudentTransfer extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'student_transfers';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'student_id',
        'from_branch_id',
        'to_branch_id',
        'effective_on',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'effective_on' => 'immutable_date',
            'approved_at' => 'immutable_datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class)->withTrashed(); // the student may have moved to another branch since
    }

    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
