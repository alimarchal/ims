<?php

namespace App\Models\Promotions;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A coupon used at enrolment. Table `coupon_redemptions` (written by CouponGuard inside the enrolment transaction). */
class CouponRedemption extends Model
{
    use BelongsToCompany, HasUuids;

    public $timestamps = false;

    protected $table = 'coupon_redemptions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['redeemed_at' => 'immutable_datetime'];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
