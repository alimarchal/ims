<?php

namespace App\Models\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Academic\Enrollment;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\BranchScope;
use App\Models\Student\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One fee event of a student's schedule. Header totals and paid_amount are maintained by DATABASE TRIGGERS from lines and
 * allocations; total/balance are generated columns; status issued/partial/paid is derived by trigger. Never set them from PHP.
 * number is assigned at issue (NumberSequenceService 'invoice').
 *
 * Table `invoices`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Invoice extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'invoices';

    /** What is still to be paid, for plain SQL: the column itself keeps the old amount of a cancelled invoice. */
    public const string OWED = "(CASE WHEN status = 'void' THEN 0 ELSE balance END)";

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'student_id',
        'enrollment_id',
        'issue_date',
        'due_date',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'due_anchor' => 'immutable_date',
            'due_offset' => 'integer',
            'due_late_since' => 'immutable_date',
            'status' => InvoiceStatus::class,
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'fine_total' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'voided_at' => 'immutable_datetime',
        ];
    }

    /** Nothing is owed on a cancelled invoice. */
    protected function balance(): Attribute
    {
        return Attribute::get(fn ($v, array $a) => ($a['status'] ?? null) === InvoiceStatus::Void->value ? '0.00' : $v);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class)->withTrashed(); // the student may have moved to another branch since
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('sort');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /** Unsettled issued invoices (matches the partial outstanding index). */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::Partial->value]);
    }

    public function scopeOverdue(Builder $query, ?string $asOf = null): Builder
    {
        return $query->outstanding()->where('due_date', '<', $asOf ?? now()->toDateString());
    }

    public function scopeDueForIssue(Builder $query, string $asOf): Builder
    {
        return $query->where('status', InvoiceStatus::Scheduled->value)->where('issue_date', '<=', $asOf);
    }
}
