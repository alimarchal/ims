<?php

namespace App\Models\Fee;

use App\Enums\DiscountType;
use App\Models\Academic\Enrollment;
use App\Models\Billing\InvoiceLine;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Lookup\Lookup;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Discount granted to an enrolment (type/value snapshot of the scheme at grant time). A manual discount (typed at the desk) has no
 * scheme: discount_scheme_id is NULL and manual_scope says how a flat amount applies ('course' = off every course, 'plan' = once).
 *
 * Table `enrollment_discounts`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class EnrollmentDiscount extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'enrollment_discounts';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'enrollment_id',
        'discount_scheme_id',
        'manual_scope',
        'type',
        'value',
        'concession_reason_id',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'type' => DiscountType::class,
            'value' => 'decimal:2',
            'approved_at' => 'immutable_datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(DiscountScheme::class, 'discount_scheme_id');
    }

    public function concessionReason(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'concession_reason_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function invoiceLines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function isManual(): bool
    {
        return $this->discount_scheme_id === null;
    }

    public function label(): string
    {
        return $this->isManual() ? __('Manual discount') : (string) $this->scheme?->name;
    }

    /** "Sibling discount 10%" / "Manual discount Rs 500" for printed documents. */
    public function summary(): string
    {
        $value = rtrim(rtrim((string) $this->value, '0'), '.');

        return $this->label().' '.($this->type === DiscountType::Percent ? $value.'%' : 'Rs '.$value.($this->manual_scope === 'course' ? ' '.__('per course') : ''));
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }
}
