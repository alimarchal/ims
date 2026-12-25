<?php

namespace App\Services\Payroll;

use App\Models\Platform\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Institute payroll settings (settings table, group `payroll`, company-wide):
 *  payroll.share_basis      'collected' (default: a fee counts in the month it is received) | 'completed' (in the month it is received AND
 *                           the course is finished, whichever is later; marks are not needed) | 'invoiced' (share of fees billed)
 *  payroll.period_start_day  first day of the pay period, 1-28 (default 1 = calendar month; 5 = 5th to 4th)
 *  payroll.share_fee_kinds  fee kinds a teacher earns a share on (default ['tuition']; fee_types.kind values)
 */
final class PayrollSettings
{
    public const BASES = ['collected', 'completed', 'invoiced'];

    public const KINDS = ['registration', 'tuition', 'diploma', 'exam', 'material', 'fine', 'other'];

    public static function basis(string $companyId): string
    {
        $v = Setting::lookup('payroll.share_basis', 'collected', $companyId, null);

        return in_array($v, self::BASES, true) ? $v : 'collected';
    }

    /** @return list<string> */
    public static function feeKinds(string $companyId): array
    {
        $v = array_values(array_intersect(self::KINDS, (array) Setting::lookup('payroll.share_fee_kinds', ['tuition'], $companyId, null)));

        return $v === [] ? ['tuition'] : $v;
    }

    public static function startDay(string $companyId): int
    {
        return max(1, min(28, (int) Setting::lookup('payroll.period_start_day', 1, $companyId, null)));
    }

    /** @param list<string> $kinds */
    public static function save(string $companyId, string $basis, array $kinds, ?int $startDay = null): void
    {
        DB::transaction(function () use ($companyId, $basis, $kinds, $startDay) {
            if ($startDay !== null) {
                Setting::put('payroll.period_start_day', max(1, min(28, $startDay)), 'payroll', null, $companyId);
            }
            Setting::put('payroll.share_basis', in_array($basis, self::BASES, true) ? $basis : 'collected', 'payroll', null, $companyId);
            Setting::put('payroll.share_fee_kinds', array_values(array_intersect(self::KINDS, $kinds)) ?: ['tuition'], 'payroll', null, $companyId);
        });
        Setting::flush();
    }
}
