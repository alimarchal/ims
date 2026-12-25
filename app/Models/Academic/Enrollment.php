<?php

namespace App\Models\Academic;

use App\Enums\EnrollmentStatus;
use App\Models\Billing\Invoice;
use App\Models\Certificate\CertificateIssue;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Fee\EnrollmentDiscount;
use App\Models\Scopes\BranchScope;
use App\Models\Student\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Student x program x pace at a branch. price_locked_as_of (NULL = follows fee revisions) replaces a separate boolean:
 * see priceLocked().
 *
 * Table `enrollments`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Enrollment extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'enrollments';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'student_id',
        'program_id',
        'pace_plan_id',
        'enrolled_on',
        'joining_date',
        'status',
        'teacher_id',
        'price_locked_as_of',
    ];

    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'enrolled_on' => 'immutable_date',
            'joining_date' => 'immutable_date',
            'price_locked_as_of' => 'immutable_date',
            'status_changed_at' => 'immutable_datetime',
            'expected_return_on' => 'immutable_date',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class)->withTrashed(); // the student may have moved to another branch since
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function pacePlan(): BelongsTo
    {
        return $this->belongsTo(PacePlan::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(EnrollmentItem::class)->orderBy('sequence');
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(EnrollmentDiscount::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(CertificateIssue::class);
    }

    public function priceLocked(): bool
    {
        return $this->price_locked_as_of !== null;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [EnrollmentStatus::Active->value, EnrollmentStatus::Frozen->value, EnrollmentStatus::Inactive->value]);
    }
}
