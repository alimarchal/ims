<?php

namespace App\Services\Payroll;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The days a payroll pays. Institute setting payroll.period_start_day = N: from day N to the day before N of the next month (1 = calendar
 * month). One payroll may have other days; payrolls of a branch follow each other without overlap. After a change of the setting the
 * days up to the new first day are paid by a short payroll of their own (bridge).
 */
final class PayPeriod
{
    /** Longest payroll in days (two months). */
    public const MAX_DAYS = 62;

    /** Period of a month by the setting. @return array{0: string, 1: string} */
    public static function ofMonth(string $month, int $startDay): array
    {
        $from = CarbonImmutable::parse($month.'-01')->addDays($startDay - 1);

        return [$from->toDateString(), $from->addMonthNoOverflow()->subDay()->toDateString()];
    }

    /** The next payroll of a branch. @return array{from: string, to: string, bridge: bool, future: bool, last: ?string} */
    public static function next(string $companyId, string $branchId): array
    {
        $day = PayrollSettings::startDay($companyId);
        $today = CarbonImmutable::today();
        $last = DB::table('payroll_runs')->where('company_id', $companyId)->where('branch_id', $branchId)->whereNull('only_profile_id')->max('ends_on');
        if ($last === null) {
            [$from, $to] = self::ofMonth(($today->day >= $day ? $today : $today->startOfMonth()->subMonth())->format('Y-m'), $day);

            return ['from' => $from, 'to' => $to, 'bridge' => false, 'future' => false, 'last' => null];
        }
        $from = CarbonImmutable::parse($last)->addDay();
        $first = $from->startOfMonth()->addDays($day - 1);      // the next first day after $from
        $to = ($first->gt($from) ? $first : $first->addMonthNoOverflow())->subDay();

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'bridge' => $from->day !== $day, 'future' => $from->gt($today), 'last' => $last];
    }

    /** First day of the month a period is listed under: the month it starts in. */
    public static function label(string $from): string
    {
        return substr($from, 0, 7).'-01';
    }

    /**
     * The months of a period, from its first day: every full one is one monthly salary, the rest is paid by its days out of the days of
     * that month (1 to 4 April = 4/30).
     *
     * @return list<array{from: string, to: string, days: int}> days = days of the full month
     */
    public static function months(string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from);
        $out = [];
        for ($i = 0; ($a = $start->addMonthsNoOverflow($i))->toDateString() <= $to; $i++) {
            $b = $start->addMonthsNoOverflow($i + 1)->subDay();
            $out[] = ['from' => $a->toDateString(), 'to' => min($to, $b->toDateString()), 'days' => self::days($a->toDateString(), $b->toDateString())];
        }

        return $out;
    }

    /**
     * The days from - to that no other payslip has paid.
     *
     * @param  list<object>  $paid  starts_on, ends_on; oldest first
     * @return list<array{string, string}>
     */
    public static function without(string $from, string $to, array $paid): array
    {
        $out = [];
        foreach ($paid as $r) {
            if ($r->ends_on < $from || $r->starts_on > $to) {
                continue;
            }
            if ($r->starts_on > $from) {
                $out[] = [$from, CarbonImmutable::parse($r->starts_on)->subDay()->toDateString()];
            }
            $from = CarbonImmutable::parse($r->ends_on)->addDay()->toDateString();
        }

        return $from <= $to ? [...$out, [$from, $to]] : $out;
    }

    public static function days(string $from, string $to): int
    {
        return $from > $to ? 0 : (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
    }

    /** "March 2027" for a calendar month, else "5 Mar - 4 Apr 2027" (numbers in Urdu text). */
    public static function title(string $from, string $to, bool $urdu = false): string
    {
        [$a, $b] = [CarbonImmutable::parse($from), CarbonImmutable::parse($to)];
        if ($a->day === 1 && $b->toDateString() === $a->endOfMonth()->toDateString()) {
            return $a->format($urdu ? 'm-Y' : 'F Y');
        }

        return $urdu ? $a->format('d-m-Y').' تا '.$b->format('d-m-Y') : $a->format($a->year === $b->year ? 'j M' : 'j M Y').' - '.$b->format('j M Y');
    }
}
