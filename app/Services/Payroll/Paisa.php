<?php

namespace App\Services\Payroll;

use App\Services\Billing\Money;

/**
 * Integer paisa arithmetic for payroll (this server has no bcmath): money in, cents out, never floats.
 * Percent values are numeric(5,2) strings ("33.33") handled as hundredths of a percent (basis points x 100).
 */
final class Paisa
{
    public static function of(string|int|float|null $money): int
    {
        return Money::cents($money);
    }

    public static function money(int $cents): string
    {
        return Money::fmt($cents);
    }

    /** "33.33" -> 3333 (hundredths of a percent). */
    public static function pct(string|int|float|null $percent): int
    {
        return Money::cents($percent);
    }

    /** $cents x $pct / 100, half away from zero. */
    public static function percentOf(int $cents, int $pctHundredths): int
    {
        return self::ratio($cents * $pctHundredths, 10000);
    }

    /** $cents x $num / $den, half away from zero. */
    public static function prorate(int $cents, int $num, int $den): int
    {
        return $den === 0 ? 0 : self::ratio($cents * $num, $den);
    }

    /** round($a / $b) half away from zero, integers only. */
    public static function ratio(int $a, int $b): int
    {
        if ($b < 0) {
            [$a, $b] = [-$a, -$b];
        }
        $q = intdiv(abs($a) * 2 + $b, 2 * $b);

        return $a < 0 ? -$q : $q;
    }

    /**
     * Split $cents over weights (largest remainder; the parts always add up exactly to $cents).
     *
     * @param  array<array-key, int>  $weights
     * @return array<array-key, int>
     */
    public static function split(int $cents, array $weights): array
    {
        $total = array_sum($weights);
        if ($total <= 0 || $weights === []) {
            return array_map(fn () => 0, $weights);
        }
        $sign = $cents < 0 ? -1 : 1;
        $abs = abs($cents);
        $parts = [];
        $rema = [];
        foreach ($weights as $k => $w) {
            $parts[$k] = intdiv($abs * $w, $total);
            $rema[$k] = ($abs * $w) % $total;
        }
        $left = $abs - array_sum($parts);
        arsort($rema);
        foreach (array_keys($rema) as $k) {
            if ($left <= 0) {
                break;
            }
            if ($weights[$k] > 0) {
                $parts[$k]++;
                $left--;
            }
        }

        return array_map(fn (int $p) => $sign * $p, $parts);
    }
}
