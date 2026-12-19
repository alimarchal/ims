<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Weight of one teacher in the fee share of a course run (default 1 when no row).
 *
 * Table `payroll_item_weights`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollItemWeight extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'payroll_item_weights';

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits, actor and ledger columns are set by services. */
    protected $fillable = ['enrollment_item_id', 'teacher_id', 'weight'];

    protected function casts(): array
    {
        return ['teacher_id' => 'integer', 'weight' => 'integer'];
    }
}
