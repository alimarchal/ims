<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Payroll of one branch for one month: draft (recalculable, adjustable) -> posted (journal via AccountingBridge) -> paid.
 *
 * Table `payroll_runs`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollRun extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'payroll_runs';

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits, actor and ledger columns are set by services. */
    protected $fillable = ['period', 'notes'];

    protected function casts(): array
    {
        return ['period' => 'immutable_date', 'share_from' => 'immutable_date', 'computed_at' => 'immutable_datetime', 'posted_at' => 'immutable_datetime', 'journal_entry_id' => 'integer', 'post_count' => 'integer'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollRunLine::class, 'run_id');
    }
}
