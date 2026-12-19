<?php

namespace App\Services\Payroll;

use App\Models\Platform\Setting;

/**
 * Institute payroll settings (settings table, group `payroll`, company-wide):
 *  payroll.share_basis      'collected' (default: share of the fees actually received) | 'invoiced' (share of fees billed)
 *  payroll.share_fee_kinds  fee kinds a teacher earns a share on (default ['tuition']; fee_types.kind values)
 */
final class PayrollSettings
{
    public const KINDS = ['registration', 'tuition', 'diploma', 'exam', 'material', 'fine', 'other'];

    public static function basis(string $companyId): string
    {
        $v = Setting::lookup('payroll.share_basis', 'collected', $companyId, null);

        return $v === 'invoiced' ? 'invoiced' : 'collected';
    }

    /** @return list<string> */
    public static function feeKinds(string $companyId): array
    {
        $v = array_values(array_intersect(self::KINDS, (array) Setting::lookup('payroll.share_fee_kinds', ['tuition'], $companyId, null)));

        return $v === [] ? ['tuition'] : $v;
    }

    /** @param list<string> $kinds */
    public static function save(string $companyId, string $basis, array $kinds): void
    {
        Setting::put('payroll.share_basis', $basis === 'invoiced' ? 'invoiced' : 'collected', 'payroll', null, $companyId);
        Setting::put('payroll.share_fee_kinds', array_values(array_intersect(self::KINDS, $kinds)) ?: ['tuition'], 'payroll', null, $companyId);
        Setting::flush();
    }
}
