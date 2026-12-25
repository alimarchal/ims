<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Services\Payroll\PayPeriod;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Payroll of one branch for some days (starts_on to ends_on, usually a month; `period` = the month it is listed under), or of one person
 * alone (only_profile_id): draft (recalculable, adjustable) -> posted (journal via AccountingBridge) -> paid.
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
        return ['period' => 'immutable_date', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'share_from' => 'immutable_date', 'computed_at' => 'immutable_datetime', 'posted_at' => 'immutable_datetime', 'journal_entry_id' => 'integer', 'post_count' => 'integer'];
    }

    /** "March 2027", or the days when it is not a calendar month. */
    public function title(bool $urdu = false): string
    {
        return PayPeriod::title($this->starts_on->toDateString(), $this->ends_on->toDateString(), $urdu);
    }

    /** Set when this payroll is one payslip approved alone. */
    public function onlyProfile(): BelongsTo
    {
        return $this->belongsTo(PayrollProfile::class, 'only_profile_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollRunLine::class, 'run_id');
    }
}
