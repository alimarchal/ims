<?php

/*
 | Accounting module manifest (see docs/design/backend-core.md). Ledger = alimarchal/laravel-chart-of-accounts, reached ONLY through
 | App\Services\Accounting\AccountingBridge. Books are per institute (accounting company) with one accounting branch per campus.
 | Branch isolation: AccountingScope (head office = accounting.consolidated.view + branches.view_all sees every branch).
 */
return [
    'label' => ['en' => 'Accounts', 'ur' => 'حسابات'],

    'permissions' => [
        'accounting.view' => ['en' => 'View accounts (balances, vouchers, chart)', 'ur' => 'حسابات دیکھیں'],
        'accounting.entries.create' => ['en' => 'Record money in / money out, transfers and bank deposits', 'ur' => 'آمدن / خرچ درج کریں'],
        'accounting.vouchers.create' => ['en' => 'Post journal vouchers (advanced)', 'ur' => 'جرنل واؤچر'],
        'accounting.vouchers.reverse' => ['en' => 'Reverse vouchers', 'ur' => 'واؤچر واپس کریں'],
        'accounting.reports.view' => ['en' => 'View financial reports', 'ur' => 'مالیاتی رپورٹس'],
        'accounting.chart.manage' => ['en' => 'Add accounts to the chart of accounts', 'ur' => 'کھاتوں کا چارٹ'],
        'accounting.periods.manage' => ['en' => 'Close and reopen accounting months', 'ur' => 'مالی مہینے بند کریں'],
        'accounting.consolidated.view' => ['en' => 'See every branch together (head office)', 'ur' => 'تمام برانچوں کا مجموعی حساب'],
    ],

    'roles' => [
        'owner' => ['*'],
        'super_admin' => ['*'],
        'head_office_admin' => ['accounting.*'],
        'accountant' => ['accounting.view', 'accounting.entries.create', 'accounting.vouchers.create', 'accounting.vouchers.reverse', 'accounting.reports.view', 'accounting.chart.manage'],
        'branch_manager' => ['accounting.view', 'accounting.reports.view'],
        'receptionist' => [],
        'teacher' => [],
        'certificate_officer' => [],
        'viewer' => [],
    ],

    // One 'Accounts' group, five entries (money out / transfer / journal are tabs of Money in / out; periods sit on the chart page).
    'nav' => [
        ['group' => 'accounts', 'key' => 'accounting-home', 'label' => ['en' => 'Accounting', 'ur' => 'اکاؤنٹنگ'], 'href' => '/accounting', 'icon' => 'accounts', 'permission' => 'accounting.view', 'order' => 10],
        ['group' => 'accounts', 'key' => 'money', 'label' => ['en' => 'Money in / out', 'ur' => 'آمدن / خرچ'], 'href' => '/accounting/money-in/create', 'icon' => 'payments', 'permission' => 'accounting.entries.create', 'order' => 20],
        ['group' => 'accounts', 'key' => 'vouchers', 'label' => ['en' => 'Vouchers', 'ur' => 'واؤچرز'], 'href' => '/accounting/vouchers', 'icon' => 'books', 'permission' => 'accounting.view', 'order' => 30],
        ['group' => 'accounts', 'key' => 'accounting-reports', 'label' => ['en' => 'Financial reports', 'ur' => 'مالیاتی رپورٹس'], 'href' => '/accounting/reports', 'icon' => 'reports', 'permission' => 'accounting.reports.view', 'order' => 40],
        ['group' => 'accounts', 'key' => 'chart', 'label' => ['en' => 'Chart & months', 'ur' => 'چارٹ اور مہینے'], 'href' => '/accounting/chart', 'icon' => 'tasks', 'permission' => 'accounting.view', 'order' => 50],
    ],
];
