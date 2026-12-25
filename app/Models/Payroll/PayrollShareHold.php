<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A student left out of a person's fee share in one payroll ("not this month"), with the reason; the money stays payable later.
 *
 * Table `payroll_share_holds`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollShareHold extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'payroll_share_holds';

    public const UPDATED_AT = null;

    protected $fillable = ['run_id', 'profile_id', 'student_id', 'reason'];
}
