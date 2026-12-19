<?php

namespace App\Services\Promotions;

use Illuminate\Support\Facades\DB;

/** Readable unique codes (no 0/O/1/I): `K7QD-M3XT`. Globally unique because the public page resolves them across institutes. */
final class CouponCodes
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function make(?string $prefix = null): string
    {
        for ($i = 0; $i < 20; $i++) {
            $code = '';
            for ($j = 0; $j < 8; $j++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $code = ($prefix ? $prefix.'-' : '').substr($code, 0, 4).'-'.substr($code, 4);
            if (! DB::table('coupons')->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new \RuntimeException('Could not generate a unique coupon code.');
    }

    /** Accepts a typed code, a pasted `.../o/CODE` link (QR scanner) or lower case; returns the canonical code or ''. */
    public static function normalize(?string $input): string
    {
        $v = trim((string) $input);
        if (preg_match('#/o/([A-Za-z0-9-]{3,30})/?(?:[?\#].*)?$#', $v, $m)) {
            $v = $m[1];
        }

        return strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $v) ?? '');
    }
}
