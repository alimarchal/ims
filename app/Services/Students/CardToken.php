<?php

namespace App\Services\Students;

/**
 * QR payload of the student card: `S1.<uuid-base64url>.<hmac>` - no name, CNIC or phone (no PII), not guessable, verifiable
 * offline by the server. Scanning opens /students/card/{token}, which needs a signed-in user with students.view.
 */
final class CardToken
{
    public static function make(string $studentId): string
    {
        $raw = (string) hex2bin(str_replace('-', '', $studentId));
        $id = rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

        return 'S1.'.$id.'.'.self::mac($id);
    }

    /** Student uuid or null when the token is malformed / forged. */
    public static function parse(string $token): ?string
    {
        if (preg_match('/^S1\.([A-Za-z0-9_-]{22})\.([A-Za-z0-9_-]{16})$/', $token, $m) !== 1 || ! hash_equals(self::mac($m[1]), $m[2])) {
            return null;
        }

        $hex = bin2hex((string) base64_decode(strtr($m[1], '-_', '+/'), true));

        return strlen($hex) === 32
            ? substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'.substr($hex, 16, 4).'-'.substr($hex, 20)
            : null;
    }

    public static function url(string $studentId): string
    {
        return url('/students/card/'.self::make($studentId));
    }

    private static function mac(string $id): string
    {
        $key = (string) config('app.key');

        return substr(rtrim(strtr(base64_encode(hash_hmac('sha256', 'student-card|'.$id, $key, true)), '+/', '-_'), '='), 0, 16);
    }
}
