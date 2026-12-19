<?php

namespace App\Services\Online;

use App\Services\Promotions\CouponCodes;
use App\Services\Promotions\PublicOffers;
use Illuminate\Support\Facades\DB;

/**
 * Live coupon check on the public form: only codes of the link's institute count, the answer is the same wording the public offer page
 * (`/o/{code}`) shows, and an unknown code looks exactly like a code of another institute. Redemption still happens at enrolment.
 */
final class CouponCheck
{
    /** @return array{status: string, code: string, headline?: string, headline_ur?: string, until?: ?string} */
    public static function check(string $companyId, ?string $input): array
    {
        $code = CouponCodes::normalize((string) $input);
        $none = ['status' => 'invalid', 'code' => $code];

        if (strlen($code) < 4 || strlen($code) > 40) {
            return $none;
        }

        if (! DB::table('coupons')->where('code', $code)->where('company_id', $companyId)->exists()) {
            return self::schemeCoupon($companyId, $code) ?? $none;
        }

        $offer = PublicOffers::find($code);
        if ($offer === null) {
            return $none;
        }

        return ['status' => (string) $offer['status'], 'code' => $code, 'headline' => (string) ($offer['headline_en'] ?? ''), 'headline_ur' => (string) ($offer['headline_ur'] ?? ''), 'until' => $offer['until'] ?? null];
    }

    /** A plain fee-discount coupon (`discount_schemes.coupon_code`), which the enrolment wizard also accepts. */
    private static function schemeCoupon(string $companyId, string $code): ?array
    {
        $s = DB::table('discount_schemes')->where('company_id', $companyId)->whereRaw('upper(coupon_code) = ?', [$code])
            ->first(['name', 'is_active', 'valid_from', 'valid_to']);
        if ($s === null) {
            return null;
        }
        $today = now()->toDateString();
        $status = match (true) {
            ! $s->is_active => 'inactive',
            $s->valid_from !== null && $s->valid_from > $today => 'upcoming',
            $s->valid_to !== null && $s->valid_to < $today => 'expired',
            default => 'valid',
        };

        return ['status' => $status, 'code' => $code, 'headline' => (string) $s->name, 'headline_ur' => '', 'until' => $s->valid_to];
    }
}
