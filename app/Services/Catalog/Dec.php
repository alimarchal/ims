<?php

namespace App\Services\Catalog;

/**
 * Exact money arithmetic on decimal strings with two decimals (integer paisa inside; no floats, no bcmath needed).
 * Amounts here are numeric(14,2): far below the 64-bit limit.
 */
final class Dec
{
    public static function cents(string|int|float|null $v): int
    {
        $s = trim((string) ($v ?? '0'));
        if ($s === '' || ! preg_match('/^(-)?(\d+)(?:\.(\d*))?$/', $s, $m)) {
            return 0;
        }

        return ($m[1] === '-' ? -1 : 1) * ((int) $m[2] * 100 + (int) str_pad(substr($m[3] ?? '', 0, 2), 2, '0'));
    }

    public static function str(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    public static function add(string|int|null ...$vals): string
    {
        return self::str(array_sum(array_map(fn ($v) => self::cents($v), $vals)));
    }

    public static function sub(string|int|null $a, string|int|null $b): string
    {
        return self::str(self::cents($a) - self::cents($b));
    }

    public static function mul(string|int|null $a, int $qty): string
    {
        return self::str(self::cents($a) * $qty);
    }

    public static function cmp(string|int|null $a, string|int|null $b): int
    {
        return self::cents($a) <=> self::cents($b);
    }

    /** $pct percent of $amount, truncated to the paisa (same as the discount maths of the billing module). $pct has at most 2 decimals. */
    public static function percentOf(string|int|null $amount, string|int|float|null $pct): string
    {
        return self::str(intdiv(self::cents($amount) * self::cents($pct), 10000));
    }

    /** amount * (1 + pct/100) rounded to the nearest multiple of $step rupees (never below zero). */
    public static function raise(string $amount, string $pct, int $step): string
    {
        $raw = intdiv(self::cents($amount) * (10000 + self::cents($pct)) + 5000, 10000); // paisa, rounded half up
        $step = max(1, $step) * 100;
        $rounded = intdiv($raw + intdiv($step, 2), $step) * $step;

        return self::str(max(0, $rounded));
    }
}
