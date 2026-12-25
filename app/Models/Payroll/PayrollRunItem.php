<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One payslip line (base, share per course, deduction, retention ...). Manual items carry a reason.
 *
 * Table `payroll_run_items`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollRunItem extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'payroll_run_items';

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits, actor and ledger columns are set by services. */
    protected $fillable = ['line_id', 'kind', 'label', 'amount', 'qty', 'rate', 'percent', 'basis', 'course_id', 'rule_id', 'advance_id', 'is_manual', 'reason', 'meta', 'sort'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'auto_amount' => 'decimal:2', 'qty' => 'decimal:2', 'rate' => 'decimal:2', 'percent' => 'decimal:2', 'basis' => 'decimal:2', 'is_manual' => 'boolean', 'meta' => 'array', 'sort' => 'integer'];
    }
}
