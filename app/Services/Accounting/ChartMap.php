<?php

namespace App\Services\Accounting;

/**
 * The IMS side of the chart: which account (code of the `institute` chart template, see config/accounting.php) plays each IMS role.
 * Provisioning stores these as account roles of the company (accounting_account_roles, role names prefixed `ims.`), so an accountant
 * can later point a role to another account without code changes; the codes here are only the defaults.
 */
final class ChartMap
{
    /** IMS role => default account code. */
    public const ROLES = [
        'ims.receivable' => '1104',          // Student Fee Receivable (marked control: receivables)
        'ims.income.tuition' => '4101',
        'ims.income.admission' => '4102',
        'ims.income.exam' => '4103',
        'ims.income.diploma' => '4110',
        'ims.income.material' => '4111',
        'ims.income.fine' => '4202',
        'ims.income.other' => '4205',
        'ims.concession' => '5207',          // Scholarship and Concession Expense (discounts)
        'ims.refunds_clearing' => '2108',    // Student Refunds Clearing
        'ims.branch_clearing' => '1190',     // advances that moved with students: what one branch owes another (0 for the whole institute)
        'ims.expense.rent' => '5102',
        'ims.expense.electricity' => '5119',
        'ims.expense.internet' => '5109',
        'ims.expense.teacher_share' => '5120',
        'ims.expense.salaries' => '5101',
        'ims.expense.stationery' => '5104',
        'ims.expense.maintenance' => '5106',
        'ims.expense.marketing' => '5121',
        'ims.expense.other' => '5199',
    ];

    /** fee_types.income_account_role (catalog) or fee kind => IMS role. */
    public const FEE_ROLE = [
        'income.tuition' => 'ims.income.tuition', 'income.admission' => 'ims.income.admission', 'income.exam' => 'ims.income.exam',
        'income.diploma' => 'ims.income.diploma', 'income.material' => 'ims.income.material', 'income.fine' => 'ims.income.fine',
        'income.other' => 'ims.income.other',
        'tuition' => 'ims.income.tuition', 'registration' => 'ims.income.admission', 'exam' => 'ims.income.exam',
        'diploma' => 'ims.income.diploma', 'material' => 'ims.income.material', 'fine' => 'ims.income.fine', 'other' => 'ims.income.other',
    ];

    /** Money In categories (simple form) => role. */
    public const MONEY_IN = [
        'tuition' => 'ims.income.tuition',
        'admission' => 'ims.income.admission',
        'exam' => 'ims.income.exam',
        'other' => 'ims.income.other',
    ];

    /** Money Out categories (simple form) => role. */
    public const MONEY_OUT = [
        'rent' => 'ims.expense.rent',
        'electricity' => 'ims.expense.electricity',
        'internet' => 'ims.expense.internet',
        'teacher_share' => 'ims.expense.teacher_share',
        'salaries' => 'ims.expense.salaries',
        'stationery' => 'ims.expense.stationery',
        'maintenance' => 'ims.expense.maintenance',
        'marketing' => 'ims.expense.marketing',
        'other' => 'ims.expense.other',
    ];

    /** Control accounts the package seeder leaves unmarked (coa_api.md section 7.3): code => control type. */
    public const CONTROL = [
        '1103' => 'receivables', '1104' => 'receivables', '2101' => 'payables',
        '1151' => 'inventory', '1152' => 'inventory', '1153' => 'inventory',
        '2103' => 'payroll', '1107' => 'tax', '2104' => 'tax',
    ];

    /** Package roles fixed on provisioning (section 7: bank role points at a GROUP in the school chart). */
    public const PACKAGE_ROLES = [
        'bank' => ['1108'],
        'control.receivables' => ['1104', '1103'],
        'aging.receivables' => ['1104', '1103'],
    ];

    /** Per-branch voucher series (code suffix = branch code): code => [name, base prefix]. */
    public const BRANCH_VOUCHERS = [
        'CRV' => 'Cash Receipt Voucher',
        'BRV' => 'Bank Receipt Voucher',
        'CPV' => 'Cash Payment Voucher',
        'BPV' => 'Bank Payment Voucher',
        'JV' => 'Journal Voucher',
    ];

    /** Payment methods that land in the cash account; everything else lands in the bank. */
    public const CASH_METHODS = ['cash'];
}
