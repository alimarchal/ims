<?php

namespace App\Models\Promotions;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A coupon code of an offer (shared or personal). Table `coupons`. */
class Coupon extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'coupons';

    protected $fillable = ['max_uses', 'expires_on'];

    protected function casts(): array
    {
        return ['expires_on' => 'immutable_date', 'is_void' => 'boolean', 'max_uses' => 'integer'];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public function sends(): HasMany
    {
        return $this->hasMany(CouponSend::class);
    }
}
