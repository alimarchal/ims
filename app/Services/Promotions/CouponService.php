<?php

namespace App\Services\Promotions;

use App\Exceptions\RuleViolation;
use App\Models\Promotions\Coupon;
use App\Models\Promotions\Offer;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Issues coupon codes of an offer: one shared code, one per recipient, or a batch of single-use codes for printing. */
final class CouponService
{
    public function __construct(private readonly CurrentTenant $tenant, private readonly AuditLogger $audit) {}

    public function shared(Offer $offer, ?string $code = null, ?int $maxUses = null, ?string $expiresOn = null): Coupon
    {
        $this->assertOpen($offer);
        $code = $code !== null && $code !== '' ? CouponCodes::normalize($code) : CouponCodes::make();
        if (strlen($code) < 4 || DB::table('coupons')->where('code', $code)->exists()) {
            throw new RuleViolation('coupon_code_taken', __('That code is already used. Choose another one.'));
        }

        return $this->insert($offer, $code, 'shared', null, null, null, $maxUses, $expiresOn);
    }

    /** One personal coupon per (offer, person); asking again returns the same coupon, so re-sending never makes a second code. */
    public function personal(Offer $offer, string $type, string $id, ?string $name = null): Coupon
    {
        $this->assertOpen($offer);
        $existing = Coupon::query()->where('offer_id', $offer->id)->where('recipient_type', $type)->where('recipient_id', $id)->first();
        if ($existing !== null) {
            if ($existing->is_void) {
                throw new RuleViolation('coupon_void', __('This person\'s coupon was cancelled.'));
            }

            return $existing;
        }

        return $this->insert($offer, CouponCodes::make(), 'personal', $type, $id, $name, 1, null);
    }

    /** @return Collection<int, Coupon> */
    public function batch(Offer $offer, int $count): Collection
    {
        $this->assertOpen($offer);
        $count = max(1, min(200, $count));

        return DB::transaction(fn () => collect(range(1, $count))->map(fn () => $this->insert($offer, CouponCodes::make(), 'batch', null, null, null, 1, null, audit: false)));
    }

    public function void(Coupon $coupon, bool $void = true): void
    {
        $coupon->forceFill(['is_void' => $void])->save();
        $this->audit->log($void ? 'coupon.voided' : 'coupon.restored', $coupon, ['code' => $coupon->code]);
    }

    /** The last day the coupon works: its own date or the offer's end, whichever comes first. */
    public static function lastDay(Coupon $coupon, ?string $schemeEnd): ?CarbonImmutable
    {
        $own = $coupon->expires_on;
        $end = $schemeEnd ? CarbonImmutable::parse($schemeEnd) : null;

        return $own && $end ? ($own->lessThan($end) ? $own : $end) : ($own ?? $end);
    }

    private function assertOpen(Offer $offer): void
    {
        if ($offer->is_paused) {
            throw new RuleViolation('offer_paused', __('This offer is paused. Resume it first.'));
        }
    }

    private function insert(Offer $offer, string $code, string $kind, ?string $type, ?string $recipient, ?string $name, ?int $max, ?string $expires, bool $audit = true): Coupon
    {
        $c = new Coupon;
        $c->forceFill([
            'offer_id' => $offer->id, 'code' => $code, 'kind' => $kind, 'recipient_type' => $type, 'recipient_id' => $recipient,
            'recipient_name' => $name !== null ? mb_substr($name, 0, 120) : null, 'max_uses' => $max, 'expires_on' => $expires,
            'created_by' => $this->tenant->user()?->id,
        ])->save();
        if ($audit) {
            $this->audit->log('coupon.issued', $c, ['code' => $code, 'kind' => $kind]);
        }

        return $c;
    }
}
