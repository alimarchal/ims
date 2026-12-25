<?php

namespace App\Models\Billing;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\BranchScope;
use App\Models\Student\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Receipt from a student. Spread over invoices by allocations(); the remainder is the student's credit. Immutable except void
 * (database trigger).
 *
 * Table `payments`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Payment extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'payments';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'student_id',
        'received_on',
        'method',
        'amount',
        'reference',
        'bank_account_id',
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'immutable_date',
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'bank_account_id' => 'integer',
            'status' => PaymentStatus::class,
            'voided_at' => 'immutable_datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class)->withTrashed(); // the student may have moved to another branch since
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PaymentAttachment::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->where('status', PaymentStatus::Posted->value);
    }
}
