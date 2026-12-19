<?php

namespace App\Services\Billing;

use NumberFormatter;

/**
 * Money in words for receipts and invoices: English ("Twelve thousand five hundred rupees only") and Urdu
 * ("بارہ ہزار پانچ سو روپے") in the South Asian grouping (ہزار، لاکھ، کروڑ، ارب). Paisa are added when present.
 */
final class AmountInWords
{
    private const UR = [
        0 => 'صفر', 1 => 'ایک', 2 => 'دو', 3 => 'تین', 4 => 'چار', 5 => 'پانچ', 6 => 'چھ', 7 => 'سات', 8 => 'آٹھ', 9 => 'نو', 10 => 'دس',
        11 => 'گیارہ', 12 => 'بارہ', 13 => 'تیرہ', 14 => 'چودہ', 15 => 'پندرہ', 16 => 'سولہ', 17 => 'سترہ', 18 => 'اٹھارہ', 19 => 'انیس', 20 => 'بیس',
        21 => 'اکیس', 22 => 'بائیس', 23 => 'تئیس', 24 => 'چوبیس', 25 => 'پچیس', 26 => 'چھبیس', 27 => 'ستائیس', 28 => 'اٹھائیس', 29 => 'انتیس', 30 => 'تیس',
        31 => 'اکتیس', 32 => 'بتیس', 33 => 'تینتیس', 34 => 'چونتیس', 35 => 'پینتیس', 36 => 'چھتیس', 37 => 'سینتیس', 38 => 'اڑتیس', 39 => 'انتالیس', 40 => 'چالیس',
        41 => 'اکتالیس', 42 => 'بیالیس', 43 => 'تینتالیس', 44 => 'چوالیس', 45 => 'پینتالیس', 46 => 'چھیالیس', 47 => 'سینتالیس', 48 => 'اڑتالیس', 49 => 'انچاس', 50 => 'پچاس',
        51 => 'اکیاون', 52 => 'باون', 53 => 'ترپن', 54 => 'چون', 55 => 'پچپن', 56 => 'چھپن', 57 => 'ستاون', 58 => 'اٹھاون', 59 => 'انسٹھ', 60 => 'ساٹھ',
        61 => 'اکسٹھ', 62 => 'باسٹھ', 63 => 'تریسٹھ', 64 => 'چونسٹھ', 65 => 'پینسٹھ', 66 => 'چھیاسٹھ', 67 => 'سڑسٹھ', 68 => 'اڑسٹھ', 69 => 'انہتر', 70 => 'ستر',
        71 => 'اکہتر', 72 => 'بہتر', 73 => 'تہتر', 74 => 'چوہتر', 75 => 'پچھتر', 76 => 'چھہتر', 77 => 'ستتر', 78 => 'اٹھہتر', 79 => 'اناسی', 80 => 'اسی',
        81 => 'اکیاسی', 82 => 'بیاسی', 83 => 'تراسی', 84 => 'چوراسی', 85 => 'پچاسی', 86 => 'چھیاسی', 87 => 'ستاسی', 88 => 'اٹھاسی', 89 => 'نواسی', 90 => 'نوے',
        91 => 'اکانوے', 92 => 'بانوے', 93 => 'ترانوے', 94 => 'چورانوے', 95 => 'پچانوے', 96 => 'چھیانوے', 97 => 'ستانوے', 98 => 'اٹھانوے', 99 => 'ننانوے',
    ];

    public static function english(string|float|int $amount): string
    {
        [$rupees, $paisa] = self::split($amount);
        $f = new NumberFormatter('en', NumberFormatter::SPELLOUT);
        $words = ucfirst(str_replace('-', ' ', (string) $f->format($rupees))).' '.($rupees === 1 ? 'rupee' : 'rupees');
        if ($paisa > 0) {
            $words .= ' and '.str_replace('-', ' ', (string) $f->format($paisa)).' paisa';
        }

        return $words.' only';
    }

    public static function urdu(string|float|int $amount): string
    {
        [$rupees, $paisa] = self::split($amount);
        $words = self::urduInt($rupees).' روپے';
        if ($paisa > 0) {
            $words .= ' اور '.self::urduInt($paisa).' پیسے';
        }

        return $words.' صرف';
    }

    public static function urduInt(int $n): string
    {
        if ($n < 100) {
            return self::UR[$n];
        }

        $parts = [];
        foreach ([[1_000_000_000, 'ارب'], [10_000_000, 'کروڑ'], [100_000, 'لاکھ'], [1_000, 'ہزار'], [100, 'سو']] as [$unit, $word]) {
            if ($n >= $unit) {
                $parts[] = self::urduInt(intdiv($n, $unit)).' '.$word;
                $n %= $unit;
            }
        }
        if ($n > 0) {
            $parts[] = self::UR[$n];
        }

        return implode(' ', $parts);
    }

    /** @return array{0: int, 1: int} */
    private static function split(string|float|int $amount): array
    {
        $cents = (int) round(abs((float) $amount) * 100);

        return [intdiv($cents, 100), $cents % 100];
    }
}
