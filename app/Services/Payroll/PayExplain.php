<?php

namespace App\Services\Payroll;

/** "How this amount was reached" in one plain line per payslip item (screen, printed payslip, live example), English or Urdu. */
final class PayExplain
{
    /** @param array<string, mixed> $i kind, qty, rate, percent, basis, meta */
    public static function how(array $i, bool $urdu = false): ?string
    {
        // changed or added by hand: the calculation no longer explains the amount
        if (($i['auto_amount'] ?? null) !== null && Paisa::of($i['auto_amount']) !== Paisa::of($i['amount'])) {
            return ($urdu ? 'ہاتھ سے درج؛ حساب کے مطابق ' : 'Set by hand; calculated ').self::rs($i['auto_amount']);
        }
        if ($i['is_manual'] ?? false) {
            return null;
        }
        $m = (array) ($i['meta'] ?? []);
        $n = self::plain($i['qty'] ?? 0);
        $rate = self::rs($i['rate'] ?? 0);
        $basis = self::rs($i['basis'] ?? 0);
        $pct = self::plain($i['percent'] ?? 0).'%';
        $ofShare = ($m['unit'] ?? 'pay') === 'share';

        return match ($i['kind']) {
            'base', 'allowance', 'fine' => self::month($i, $m, $urdu),
            'share', 'clawback' => ($urdu ? "{$n} طلبہ، فیس " : $n.' '.($n === '1' ? 'student' : 'students').', fees ')."{$basis} × {$pct}",
            'per_class' => ($urdu ? "{$n} کلاسیں × {$rate}" : "{$n} classes × {$rate}").(($m['half'] ?? false) ? ' ÷ 2' : ''),
            'per_hour' => ($urdu ? "{$n} گھنٹے × {$rate}" : "{$n} hours × {$rate}").(($m['half'] ?? false) ? ' ÷ 2' : ''),
            'per_student' => ($urdu ? "{$n} طلبہ × {$rate}" : "{$n} ".($n === '1' ? 'student' : 'students')." × {$rate}").(isset($m['part']) ? " × {$m['part'][0]} ÷ {$m['part'][1]} ".($urdu ? 'دن' : 'days') : '')
                .(isset($m['before']) ? ($urdu ? '، منہا مہینے کے دوسرے دنوں کا ' : ', less for the other days of the month ').self::rs($m['before']) : ''),
            'absence' => isset($m['leave_id']) ? self::away($i, $m, $urdu) : (($m['fixed'] ?? true) || (float) ($i['rate'] ?? 0) <= 0 ? null : "{$n} × {$rate}"),
            'retention' => ($urdu ? ($ofShare ? 'فیس کا حصہ ' : 'تنخواہ ') : ($ofShare ? 'Fee share ' : 'Pay '))."{$basis} × {$pct}",
            'deduction' => ! ($m['carried'] ?? false) ? null : ($urdu ? "پچھلی تنخواہوں سے واجب {$basis}، اس کے بعد باقی " : "Owed from earlier payrolls {$basis}, left after this ").self::rs($m['left'] ?? 0),
            default => null,
        };
    }

    /** "Rs 31,000 × 15 ÷ 31 days" @param array<string, mixed> $i @param array<string, mixed> $m */
    private static function away(array $i, array $m, bool $urdu): ?string
    {
        if ($m['fixed'] ?? false) {
            return null;
        }
        $of = ($m['cut'] ?? null) === 'share' ? ($urdu ? 'فیس کا حصہ ' : 'Fee share ').self::rs($i['basis'] ?? 0) : self::rs($i['rate'] ?? 0);

        return $of.' × '.self::plain($i['qty'] ?? 0)." ÷ {$m['days_in_month']} ".($urdu ? 'دن' : 'days').(($m['half'] ?? false) ? ' ÷ 2' : '');
    }

    /** @param array<string, mixed> $i @param array<string, mixed> $m */
    private static function month(array $i, array $m, bool $urdu): ?string
    {
        $parts = [];
        $days = (int) ($i['qty'] ?? 0);
        $of = (int) ($m['days_in_month'] ?? 0);
        if ($of > 0) {
            $parts[] = $days < $of
                ? self::rs($i['rate'] ?? 0)." × {$days} ÷ {$of} ".($urdu ? 'دن' : 'days')
                : ($urdu ? 'پورا مہینہ' : 'Full month');
        }
        if (isset($m['hours'])) {
            $parts[] = self::hours($m['hours'], $m['time_from'] ?? null, $m['time_to'] ?? null, $urdu);
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    /** "8 hours a day (09:00-17:00)" */
    public static function hours(string|float $hours, ?string $from, ?string $to, bool $urdu = false): string
    {
        return ($urdu ? 'روزانہ '.self::plain($hours).' گھنٹے' : self::plain($hours).' hours a day')
            .($from !== null && $to !== null ? ' ('.substr($from, 0, 5).'-'.substr($to, 0, 5).')' : '');
    }

    /** "Rs 6,000" / "Rs 6,000.50" */
    public static function rs(string|int|float|null $money): string
    {
        $c = Paisa::of($money);

        return 'Rs '.number_format($c / 100, $c % 100 === 0 ? 0 : 2);
    }

    /** "50.00" -> "50", "2.50" -> "2.5" */
    private static function plain(string|int|float|null $v): string
    {
        return rtrim(rtrim(Paisa::money(Paisa::of($v)), '0'), '.');
    }
}
