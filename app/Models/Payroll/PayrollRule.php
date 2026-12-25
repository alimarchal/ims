<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Effective-dated pay rule of a profile (EXCLUDE constraint: no overlap for the same kind and scope).
 *
 * Table `payroll_rules`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollRule extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'payroll_rules';

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits, actor and ledger columns are set by services. */
    protected $fillable = ['profile_id', 'kind', 'amount', 'percent', 'unit', 'cap', 'label', 'branch_id', 'course_id', 'program_id', 'student_id', 'enrollment_id', 'effective_from', 'effective_to', 'reason', 'time_from', 'time_to'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'percent' => 'decimal:2', 'cap' => 'decimal:2', 'effective_from' => 'immutable_date', 'effective_to' => 'immutable_date'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PayrollProfile::class, 'profile_id');
    }
}
