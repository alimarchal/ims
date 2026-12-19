<?php

namespace App\Services\Students;

/** Canonical contact values: phones in E.164 (Pakistan), e-mails lower-case; CNIC as 13 digits. */
final class ContactNormalizer
{
    /** 0300-1234567 / 3001234567 / 923001234567 / +92 300 1234567 / 0092... -> +923001234567; null when not a plausible PK number. */
    public static function phone(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        $digits = preg_replace('/\D+/', '', strtr($raw, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']));

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0092')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '92') && strlen($digits) >= 11) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (preg_match('/^3\d{9}$/', $digits) === 1 || preg_match('/^[2-9]\d{8,9}$/', $digits) === 1) {
            return '+92'.$digits;
        }

        return null;
    }

    public static function isPkMobile(string $e164): bool
    {
        return preg_match('/^\+923\d{9}$/', $e164) === 1;
    }

    public static function value(string $kind, string $raw): string
    {
        return $kind === 'email' ? mb_strtolower(trim($raw)) : (self::phone($raw) ?? trim($raw));
    }

    public static function cnic(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);

        return $digits === '' ? null : $digits;
    }

    /** 0300-1234567 display form. */
    public static function display(string $value): string
    {
        if (preg_match('/^\+923\d{9}$/', $value) === 1) {
            return '0'.substr($value, 3, 3).'-'.substr($value, 6);
        }

        if (str_starts_with($value, '+92')) {
            return '0'.substr($value, 3);
        }

        return $value;
    }
}
