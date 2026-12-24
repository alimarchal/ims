<?php

namespace App\Support\Validation;

use App\Services\Crm\Phone;
use App\Services\Students\ContactNormalizer;

/**
 * Pakistani identifiers: one place that turns what people type (0300-1234567, +92 300 1234567, 0092..., Urdu digits,
 * 12345-1234567-1 with or without dashes) into the canonical stored form, and says whether a value is plausible.
 *
 * Canonical forms: phones E.164 (`+923001234567`, landlines `+925822123456`), CNIC / B-Form 13 digits, e-mail lower-case.
 */
final class Pk
{
    private const URDU = ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];

    public static function latinDigits(string $raw): string
    {
        return strtr($raw, self::URDU);
    }

    /** E.164 mobile (`+923xxxxxxxxx`) or null. */
    public static function mobile(mixed $raw): ?string
    {
        $e164 = ContactNormalizer::phone(self::latinDigits((string) $raw));

        return $e164 !== null && ContactNormalizer::isPkMobile($e164) ? $e164 : null;
    }

    /** E.164 landline (not a mobile) or null. */
    public static function landline(mixed $raw): ?string
    {
        $e164 = ContactNormalizer::phone(self::latinDigits((string) $raw));

        return $e164 !== null && ! ContactNormalizer::isPkMobile($e164) ? $e164 : null;
    }

    /** Mobile or landline in E.164; with $international also other countries' `+<cc>...` numbers. */
    public static function phone(mixed $raw, bool $international = false): ?string
    {
        $raw = self::latinDigits(trim((string) $raw));

        return $international ? Phone::normalize($raw) : ContactNormalizer::phone($raw);
    }

    /** 13 digits (dashes / spaces / Urdu digits accepted) or null when it is not 13 digits. */
    public static function cnic(mixed $raw): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', self::latinDigits((string) $raw));

        return strlen($digits) === 13 ? $digits : null;
    }

    /**
     * Sanity check on a 13-digit CNIC / B-Form: the first digit is the province code (1-9, never 0), and the number is not a
     * placeholder such as 00000-0000000-0, 11111-1111111-1 or 12345-6789012-3.
     */
    public static function cnicPlausible(string $digits): bool
    {
        if (preg_match('/^[1-9]\d{12}$/', $digits) !== 1) {
            return false;
        }

        if (count(array_unique(str_split($digits))) === 1) {
            return false;
        }

        return ! in_array($digits, ['1234567890123', '1234567891234', '9876543210987'], true);
    }

    public static function email(mixed $raw): ?string
    {
        $v = mb_strtolower(trim((string) $raw));

        return $v === '' ? null : $v;
    }

    /** `12500`, `12,500.50`, `Rs 1,000`, Urdu digits -> `12500` / `12500.50`; anything else is returned trimmed (the rule then fails). */
    public static function amount(mixed $raw): mixed
    {
        if (! is_string($raw)) {
            return $raw;
        }

        $v = trim(self::latinDigits($raw));
        $clean = (string) preg_replace('/^(rs\.?|pkr)\s*/i', '', str_replace([',', ' '], '', $v));

        return preg_match('/^-?\d+(\.\d+)?$/', $clean) === 1 ? $clean : $v;
    }

    /** Pakistani 2-digit area codes (Karachi 021, Lahore 042, Islamabad 051 ...); AJK / GB (058xx) use 4 digits, the rest 3. */
    private const AREA2 = ['21', '22', '41', '42', '51', '52', '55', '61', '71', '81', '91'];

    /**
     * `+923001234567` -> `0300-1234567`, `+92511234567` -> `051-1234567`, `+925822123456` -> `05822-123456`; foreign numbers and
     * legacy free text unchanged. Same grouping as the PhoneInput mask.
     */
    public static function displayPhone(?string $e164): ?string
    {
        if ($e164 === null || ! str_starts_with($e164, '+92')) {
            return $e164;
        }

        $local = '0'.preg_replace('/\D+/', '', substr($e164, 3)); // older records hold +92-5822-000000
        $area = str_starts_with($local, '03') ? 4 : (in_array(substr($local, 1, 2), self::AREA2, true) ? 3 : (str_starts_with($local, '058') ? 5 : 4));

        return substr($local, 0, $area).'-'.substr($local, $area);
    }

    public static function displayCnic(?string $digits): ?string
    {
        return $digits !== null && strlen($digits) === 13 ? substr($digits, 0, 5).'-'.substr($digits, 5, 7).'-'.substr($digits, 12) : $digits;
    }
}
