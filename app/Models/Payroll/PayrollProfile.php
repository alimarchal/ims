<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The person paid: a teacher (users.id) or non-login staff. Home branch = where fixed pay, deductions and retention are booked.
 *
 * Table `payroll_profiles`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollProfile extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'payroll_profiles';

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits, actor and ledger columns are set by services. */
    protected $fillable = ['user_id', 'name', 'designation', 'phone', 'cnic', 'bank_account', 'joined_on', 'left_on', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'joined_on' => 'immutable_date', 'left_on' => 'immutable_date', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(PayrollRule::class, 'profile_id');
    }
}
