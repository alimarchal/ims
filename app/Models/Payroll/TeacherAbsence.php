<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A leave / absent day or missed classes of a profile; unpaid ones feed payroll deductions.
 *
 * Table `teacher_absences`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class TeacherAbsence extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'teacher_absences';

    /** Mass-assignable whitelist; company_id/branch_id come from the tenant traits, actor and ledger columns are set by services. */
    protected $fillable = ['profile_id', 'absent_on', 'kind', 'is_paid', 'classes_missed', 'deduct_amount', 'reason'];

    protected function casts(): array
    {
        return ['absent_on' => 'immutable_date', 'is_paid' => 'boolean', 'classes_missed' => 'integer', 'deduct_amount' => 'decimal:2'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PayrollProfile::class, 'profile_id');
    }
}
