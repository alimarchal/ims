<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Absence from one day to another: unpaid, half paid, paid, or a typed amount cut for the whole time. Cuts the fixed salary by calendar
 * days; the fee share only with `cut_share`. Single days and missed classes are TeacherAbsence.
 *
 * Table `payroll_leaves`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollLeave extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    public const PAY = ['unpaid', 'half', 'paid', 'custom'];

    protected $table = 'payroll_leaves';

    protected $fillable = ['profile_id', 'starts_on', 'ends_on', 'pay', 'amount', 'cut_share', 'reason'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'amount' => 'decimal:2', 'cut_share' => 'boolean'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PayrollProfile::class, 'profile_id');
    }
}
