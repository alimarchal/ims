<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Payslip of one person in a run. earnings/deductions/retention/recovery cache the items; net is generated.
 *
 * Table `payroll_run_lines`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollRunLine extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'payroll_run_lines';

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits, actor and ledger columns are set by services. */
    protected $fillable = ['run_id', 'profile_id', 'name', 'designation'];

    protected function casts(): array
    {
        return ['earnings' => 'decimal:2', 'deductions' => 'decimal:2', 'retention' => 'decimal:2', 'recovery' => 'decimal:2', 'net' => 'decimal:2', 'by_hand' => 'boolean', 'auto_net' => 'decimal:2', 'hand_auto_net' => 'decimal:2', 'paid_on' => 'immutable_date', 'payment_entry_id' => 'integer'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'run_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollRunItem::class, 'line_id');
    }
}
