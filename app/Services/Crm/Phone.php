<?php

namespace App\Services\Crm;

use App\Services\Students\ContactNormalizer;

/** Phone / e-mail canonical forms for the CRM: Pakistan numbers become +92..., other international numbers keep their +country code. */
final class Phone
{
    public static function normalize(?string $raw): ?string
    {
        $raw = trim((string) $raw);

        if ($raw === '') {
            return null;
        }

        // Excel turns 3001234567 into 3.001234567E+9 or 9.23001234567E+11
        if (preg_match('/^\d+(\.\d+)?[eE]\+?\d+$/', $raw) === 1) {
            $raw = number_format((float) $raw, 0, '', '');
        }

        $pk = ContactNormalizer::phone($raw);

        if ($pk !== null) {
            return $pk;
        }

        if (str_starts_with($raw, '+')) {
            $digits = preg_replace('/\D+/', '', $raw) ?? '';

            return preg_match('/^[1-9]\d{9,14}$/', $digits) === 1 && ! str_starts_with($digits, '92') ? '+'.$digits : null;
        }

        return null;
    }

    public static function email(?string $raw): ?string
    {
        $v = mb_strtolower(trim((string) $raw));

        return $v !== '' && filter_var($v, FILTER_VALIDATE_EMAIL) !== false && mb_strlen($v) <= 190 ? $v : null;
    }

    /** 0300-1234567 for display and exports. */
    public static function display(?string $e164): ?string
    {
        return $e164 === null ? null : ContactNormalizer::display($e164);
    }
}
