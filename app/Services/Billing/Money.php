<?php

namespace App\Services\Billing;

/**
 * Exact money arithmetic on integer paisa (no bcmath needed): inputs are decimal strings/numbers with up to 2 decimals,
 * outputs are "1234.50" strings. Percentages round half up to the paisa.
 */
final class Money
{
    public static function cents(string|int|float|null $v): int
    {
        $s = trim((string) ($v ?? '0'));
        if ($s === '') {
            return 0;
        }
        $neg = str_starts_with($s, '-');
        $s = ltrim($s, '+-');
        [$int, $frac] = array_pad(explode('.', $s, 2), 2, '');
        $frac = substr($frac.'000', 0, 3);
        $c = (int) $int * 100 + (int) substr($frac, 0, 2) + ((int) $frac[2] >= 5 ? 1 : 0);

        return $neg ? -$c : $c;
    }

    public static function fmt(int $cents): string
    {
        $neg = $cents < 0;
        $cents = abs($cents);

        return ($neg ? '-' : '').intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function norm(string|int|float|null $v): string
    {
        return self::fmt(self::cents($v));
    }

    public static function add(string|int|float|null ...$values): string
    {
        return self::fmt(array_sum(array_map(self::cents(...), $values)));
    }

    public static function sub(string|int|float|null $a, string|int|float|null $b): string
    {
        return self::fmt(self::cents($a) - self::cents($b));
    }

    public static function cmp(string|int|float|null $a, string|int|float|null $b): int
    {
        return self::cents($a) <=> self::cents($b);
    }

    public static function mul(string|int|float|null $a, int $qty): string
    {
        return self::fmt(self::cents($a) * $qty);
    }

    /** $a * $percent / 100, rounded half up to the paisa. */
    public static function percent(string|int|float|null $a, string|int|float $percent): string
    {
        // percent has at most 2 decimals: work in hundredths of a percent
        $p = self::cents($percent);

        return self::fmt(intdiv(abs(self::cents($a) * $p) * 2 + 10000, 20000) * ((self::cents($a) * $p) < 0 ? -1 : 1));
    }

    public static function min(string|int|float|null $a, string|int|float|null $b): string
    {
        return self::cmp($a, $b) <= 0 ? self::norm($a) : self::norm($b);
    }

    public static function positive(string|int|float|null $a): bool
    {
        return self::cents($a) > 0;
    }
}
