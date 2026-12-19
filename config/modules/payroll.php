<?php

/*
 | Payroll & teacher compensation (docs/guides/payroll.md). Ledger postings go through App\Services\Accounting\AccountingBridge
 | (PostsPayroll). Branch isolation: every run / profile / absence / advance / security entry is branch-scoped (BelongsToBranch);
 | head office (branches.view_all) works across branches with "All branches" selected.
 */
return [
    'label' => ['en' => 'Payroll', 'ur' => 'تنخواہیں'],

    'permissions' => [
        'payroll.view' => ['en' => 'View payroll, payslips and staff pay', 'ur' => 'تنخواہیں دیکھیں'],
        'payroll.manage' => ['en' => 'Prepare payroll: staff, absences, advances, adjustments', 'ur' => 'تنخواہیں تیار کریں'],
        'payroll.approve' => ['en' => 'Approve payroll (posts it to the accounts) and undo approval', 'ur' => 'تنخواہیں منظور کریں'],
        'payroll.pay' => ['en' => 'Pay salaries, refund security deposits', 'ur' => 'تنخواہیں ادا کریں'],
        'payroll.rules.manage' => ['en' => 'Set pay rules (salary, fee share %, deductions, security)', 'ur' => 'تنخواہ کے اصول'],
        'payroll.own' => ['en' => 'See own payslips', 'ur' => 'اپنی تنخواہ کی پرچیاں'],
    ],

    'roles' => [
        'owner' => ['*'],
        'super_admin' => ['*'],
        'head_office_admin' => ['payroll.*'],
        'accountant' => ['payroll.view', 'payroll.pay'],
        'branch_manager' => ['payroll.view', 'payroll.approve'],
        'receptionist' => [],
        'teacher' => ['payroll.own'],
        'certificate_officer' => [],
        'viewer' => [],
    ],

    'nav' => [
        ['group' => 'accounts', 'key' => 'payroll', 'label' => ['en' => 'Payroll', 'ur' => 'تنخواہیں'], 'href' => '/payroll', 'icon' => 'refunds', 'permission' => 'payroll.view', 'order' => 60],
        ['group' => 'accounts', 'key' => 'my-payslips', 'label' => ['en' => 'My payslips', 'ur' => 'میری تنخواہ'], 'href' => '/payroll/my', 'icon' => 'receipts', 'permission' => 'payroll.own', 'order' => 70],
    ],

    'numbering' => [
        'payroll_run' => ['prefix' => 'PAY-{branch}-{yy}-', 'padding' => 4, 'scope' => 'branch', 'yearly' => true],
    ],
];
