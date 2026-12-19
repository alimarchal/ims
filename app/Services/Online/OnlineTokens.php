<?php

namespace App\Services\Online;

use Illuminate\Support\Str;

/**
 * Opaque identifiers of the public pages. Short link codes and references are random (unguessable, no PII); the status / manage tokens
 * are an HMAC of the row id with the app key (so the link can be shown again) and only their SHA-256 is stored.
 */
final class OnlineTokens
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public static function linkCode(): string
    {
        return self::random(7, '23456789abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ');
    }

    /** `R` (registration) or `B` (booking) + 7 characters without look-alikes (0/O, 1/I/L). */
    public static function reference(string $prefix): string
    {
        return $prefix.self::random(7, self::ALPHABET);
    }

    public static function forRow(string $kind, string $id): string
    {
        $raw = hash_hmac('sha256', $kind.'|'.$id, (string) config('app.key'), true);

        return substr(rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 0, 32);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function looksValid(string $token): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{32}$/', $token) === 1;
    }

    public static function statusUrl(string $id): string
    {
        return rtrim((string) config('app.url'), '/').'/r/'.self::forRow('reg', $id);
    }

    public static function manageUrl(string $id): string
    {
        return rtrim((string) config('app.url'), '/').'/a/'.self::forRow('book', $id);
    }

    private static function random(int $length, string $alphabet): string
    {
        $out = '';
        $max = strlen($alphabet) - 1;
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }

        return $out;
    }

    public static function ipHash(?string $ip): ?string
    {
        return $ip === null ? null : hash_hmac('sha256', $ip, (string) config('app.key'));
    }

    public static function nonce(): string
    {
        return (string) Str::uuid();
    }
}
