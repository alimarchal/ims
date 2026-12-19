<?php

namespace App\Models\Fee;

use App\Enums\DiscountType;
use App\Enums\FeeKind;
use App\Models\Concerns\BelongsToCompany;
use App\Services\Billing\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Percent / flat concession, optional coupon code. Fee kinds: feeKinds() (none = every kind).
 *
 * Table `discount_schemes`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class DiscountScheme extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'discount_schemes';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'code',
        'name',
        'type',
        'value',
        'valid_from',
        'valid_to',
        'coupon_code',
        'max_redemptions',
        'requires_approval',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'type' => DiscountType::class,
            'value' => 'decimal:2',
            'valid_from' => 'immutable_date',
            'valid_to' => 'immutable_date',
            'max_redemptions' => 'integer',
            'requires_approval' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function feeKinds(): HasMany
    {
        return $this->hasMany(DiscountSchemeFeeKind::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(EnrollmentDiscount::class);
    }

    public function scopeAvailableOn(Builder $query, string $date): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $date))
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date));
    }

    /** Discount for one line of `$gross` of fee kind `$kind` (needs feeKinds loaded). Never more than the line. */
    public function discountFor(string $gross, FeeKind $kind): string
    {
        if ($this->feeKinds->isNotEmpty() && ! $this->feeKinds->contains(fn ($k) => $k->fee_kind === $kind)) {
            return '0.00';
        }

        // integer paisa maths (half up to the paisa), no ext-bcmath needed
        $value = $this->type === DiscountType::Percent
            ? Money::percent($gross, (string) $this->value)
            : Money::norm((string) $this->value);

        return Money::min($value, $gross);
    }
}
