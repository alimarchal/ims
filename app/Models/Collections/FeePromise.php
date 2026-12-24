<?php

namespace App\Models\Collections;

use App\Models\Billing\Invoice;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\BranchScope;
use App\Models\Student\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Will pay on <date>" note of the Today desk (student, optionally one invoice). Table `fee_promises`.
 * status: open | cancelled. A promise is "kept" when the invoice is paid and "broken" when its date passed and it is still unpaid:
 * both are derived, never stored.
 */
class FeePromise extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'fee_promises';

    protected $fillable = ['student_id', 'invoice_id', 'promised_date', 'note'];

    protected function casts(): array
    {
        return ['promised_date' => 'immutable_date', 'cancelled_at' => 'immutable_datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class)->withTrashed(); // the student may have moved to another branch since
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
