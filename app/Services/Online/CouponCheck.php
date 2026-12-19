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
            return $none;
        }

        $offer = PublicOffers::find($code);
        if ($offer === null) {
            return $none;
        }

        return ['status' => (string) $offer['status'], 'code' => $code, 'headline' => (string) ($offer['headline_en'] ?? ''), 'headline_ur' => (string) ($offer['headline_ur'] ?? ''), 'until' => $offer['until'] ?? null];
    }
}
