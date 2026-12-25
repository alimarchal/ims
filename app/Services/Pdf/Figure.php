<?php

namespace App\Services\Pdf;

/** Figures on printed financial documents: thousands separators, negatives in brackets, zero as "-". */
final class Figure
{
    public static function money(mixed $value, int $decimals = 2): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $rounded = round((float) $value, $decimals);
        if ($rounded == 0.0) {
            return '-';
        }
        $text = number_format(abs($rounded), $decimals);

        return $rounded < 0 ? '('.$text.')' : $text;
    }

    /** Sum of one column in whole paisa, so no rounding drift. @param iterable<array<string, mixed>|object> $rows */
    public static function sum(iterable $rows, string $key): string
    {
        $paisa = 0;
        foreach ($rows as $row) {
            $paisa += (int) round((float) (is_array($row) ? ($row[$key] ?? 0) : ($row->{$key} ?? 0)) * 100);
        }

        return sprintf('%s%d.%02d', $paisa < 0 ? '-' : '', intdiv(abs($paisa), 100), abs($paisa) % 100);
    }
}
