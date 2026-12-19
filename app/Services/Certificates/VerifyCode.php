<?php

namespace App\Services\Certificates;

/**
 * 8-character public verification codes. Base32 alphabet (A-Z, 2-7 as the database CHECK requires) without the letters that
 * are easily confused on print or by voice (I, L, O): 29 symbols, 29^8 (about 5e11) codes, drawn from a CSPRNG so a code
 * cannot be guessed from a neighbour. Uniqueness is guaranteed by the UNIQUE constraint; the issuer retries on a collision.
 */
final class VerifyCode
{
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ234567';

    public const LENGTH = 8;

    public static function generate(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }

    /** What a person typed (spaces, dashes, lower case) -> canonical code, or null when it cannot be a code. */
    public static function normalize(string $input): ?string
    {
        $code = strtoupper(preg_replace('/[\s\-_.]+/', '', $input) ?? '');

        return preg_match('/^['.self::ALPHABET.']{'.self::LENGTH.'}$/', $code) === 1 ? $code : null;
    }
}
