<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Security deposit ledger of a profile: retain / release (payroll) and refund (cash at exit).
 *
 * Table `payroll_security_entries`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollSecurityEntry extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'payroll_security_entries';

    public const UPDATED_AT = null;

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits, actor and ledger columns are set by services. */
    protected $fillable = ['profile_id', 'kind', 'amount', 'entry_on', 'run_id', 'line_id', 'method', 'note'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'entry_on' => 'immutable_date', 'journal_entry_id' => 'integer'];
    }
}
