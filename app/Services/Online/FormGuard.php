<?php

namespace App\Services\Online;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Captcha-free anti-spam for the public forms:
 *  - honeypot: a visually hidden `website` field people never fill;
 *  - time trap: the encrypted form token carries the time the form was shown; faster than MIN_SECONDS or older than MAX_SECONDS is refused;
 *  - adaptive maths question: after a few submissions from the same IP the token carries a small sum whose answer the server checks;
 *  - the token's nonce is the idempotency key, so a double click / resend creates one record.
 */
final class FormGuard
{
    public const MIN_SECONDS = 3;

    public const MAX_SECONDS = 7200;

    public const CHALLENGE_AFTER = 3;

    /** @return array{token: string, question: ?string} */
    public static function issue(string $scope, Request $request): array
    {
        $challenge = RateLimiter::attempts(self::ipKey($request)) >= self::CHALLENGE_AFTER;
        $a = random_int(2, 9);
        $b = random_int(1, 9);
        $payload = ['s' => $scope, 't' => now()->getTimestamp(), 'n' => (string) Str::uuid(), 'c' => $challenge ? $a + $b : null];

        return ['token' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), 'question' => $challenge ? "{$a} + {$b}" : null];
    }

    /** Checks honeypot, timing and the optional sum; returns the nonce (idempotency key). Throws a generic 422 otherwise. */
    public static function verify(Request $request, string $scope): string
    {
        $fail = fn () => throw ValidationException::withMessages(['form' => __('We could not accept the form. Please wait a moment and try again.')]);

        if (trim((string) $request->input('website', '')) !== '') {
            $fail();
        }

        try {
            $p = json_decode(Crypt::decryptString((string) $request->input('form_token', '')), true, 4, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            $fail();
        }

        if (! is_array($p) || ($p['s'] ?? null) !== $scope || ! is_int($p['t'] ?? null) || ! is_string($p['n'] ?? null) || ! Str::isUuid($p['n'])) {
            $fail();
        }

        $age = now()->getTimestamp() - $p['t'];
        if ($age < self::MIN_SECONDS || $age > self::MAX_SECONDS) {
            $fail();
        }

        if (($p['c'] ?? null) !== null && (int) $request->input('answer') !== (int) $p['c']) {
            throw ValidationException::withMessages(['answer' => __('Please answer the small sum.')]);
        }

        return $p['n'];
    }

    public static function ipKey(Request $request): string
    {
        return 'online-ip:'.OnlineTokens::ipHash($request->ip());
    }
}
