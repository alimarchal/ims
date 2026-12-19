<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Salary advance or loan paid out in cash/bank and recovered in instalments by payroll runs.
 *
 * Table `payroll_advances`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollAdvance extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'payroll_advances';

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits, actor and ledger columns are set by services. */
    protected $fillable = ['profile_id', 'kind', 'amount', 'instalment', 'given_on', 'method', 'reason'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'instalment' => 'decimal:2', 'given_on' => 'immutable_date', 'voided_at' => 'immutable_datetime', 'journal_entry_id' => 'integer'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PayrollProfile::class, 'profile_id');
    }
}
