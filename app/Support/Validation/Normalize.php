<?php

namespace App\Support\Validation;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Rewrites request input into its canonical form before validation, so the rules check (and the controller stores) one format.
 * A value that cannot be normalised is left as typed so its rule fails with a friendly message.
 *
 *     Normalize::request($request, ['phone' => 'phone', 'cnic' => 'cnic', 'email' => 'email', 'items.*.amount' => 'amount']);
 *
 * Kinds: mobile, phone, phone_intl, cnic, email, amount, percent, code (upper-case, trimmed), text (trimmed).
 */
final class Normalize
{
    /** @param array<string, string> $spec key (dot / `*` wildcards allowed) => kind */
    public static function request(Request $request, array $spec): void
    {
        $all = $request->all();
        $touched = [];

        foreach ($spec as $pattern => $kind) {
            $keys = str_contains($pattern, '*') ? array_filter(array_keys(Arr::dot($all)), fn ($k) => Str::is($pattern, (string) $k)) : [$pattern];

            foreach ($keys as $key) {
                if (! Arr::has($all, $key)) {
                    continue;
                }

                $value = Arr::get($all, $key);
                $new = self::value($kind, $value);

                if ($new !== $value) {
                    Arr::set($all, $key, $new);
                    $touched[explode('.', (string) $key)[0]] = true;
                }
            }
        }

        if ($touched !== []) {
            $request->merge(array_intersect_key($all, $touched));
        }
    }

    public static function value(string $kind, mixed $value): mixed
    {
        if ($value === null || is_array($value) || is_bool($value)) {
            return $value;
        }

        $s = trim((string) $value);

        if ($s === '') {
            return null;
        }

        return match ($kind) {
            'mobile' => Pk::mobile($s) ?? $s,
            'phone' => Pk::phone($s) ?? $s,
            'phone_intl' => Pk::phone($s, true) ?? $s,
            'cnic' => Pk::cnic($s) !== null && preg_match('/^\d{5}[-\s]?\d{7}[-\s]?\d$/', Pk::latinDigits($s)) === 1 ? Pk::cnic($s) : $s,
            'email' => Pk::email($s),
            'amount', 'percent' => Pk::amount(rtrim($s, '%')),
            'code' => mb_strtoupper((string) preg_replace('/\s+/', '', $s)),
            default => $s,
        };
    }
}
