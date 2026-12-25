<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One-off earning or deduction of a person for one month (e.g. an incentive for a student). The payroll of that month picks it up.
 *
 * Table `payroll_extras`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollExtra extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'payroll_extras';

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits. */
    protected $fillable = ['profile_id', 'period', 'direction', 'label', 'amount', 'student_id', 'reason'];

    protected function casts(): array
    {
        return ['period' => 'immutable_date', 'amount' => 'decimal:2'];
    }
}
