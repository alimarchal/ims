<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Fee money (allocation or invoice line) a fee share was computed from; counted = part of a posted run.
 *
 * Table `payroll_share_basis`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollShareBasis extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'payroll_share_basis';

    public const UPDATED_AT = null;

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits, actor and ledger columns are set by services. */
    protected $fillable = ['branch_id', 'run_id', 'line_id', 'profile_id', 'source', 'source_key', 'allocation_id', 'invoice_line_id', 'invoice_id', 'payment_id', 'student_id', 'course_id', 'program_id', 'basis_on', 'fee_amount', 'weight_share', 'percent', 'share_amount', 'rule_id', 'left_out'];

    protected function casts(): array
    {
        return ['basis_on' => 'immutable_date', 'fee_amount' => 'decimal:2', 'weight_share' => 'decimal:4', 'percent' => 'decimal:2', 'share_amount' => 'decimal:2', 'counted' => 'boolean', 'left_out' => 'boolean'];
    }
}
