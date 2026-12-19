<?php

/*
 | Reporting (docs/guides/reports.md): the printable teacher x hour matrix and capacity matrices, the daily fee print desk,
 | the reminder plan, decision (business) reports and the custom report builder. Routes: routes/reporting.php (/reporting/*).
 | A user who is only a teacher sees only their own row of the matrix (enforced by App\Services\Reporting\SlotMatrix).
 */
return [
    'label' => ['en' => 'Reports and printing', 'ur' => 'رپورٹس اور پرنٹ'],

    'permissions' => [
        'reports.matrix' => ['en' => 'Timetable matrix: teachers x hours (teachers: own row)', 'ur' => 'ٹائم ٹیبل میٹرکس'],
        'reports.capacity' => ['en' => 'Free capacity by teacher, class / lab and course', 'ur' => 'خالی گنجائش'],
        'reports.fee_day' => ['en' => 'Daily fee print (all invoices / receipts of a day)', 'ur' => 'روزانہ فیس پرنٹ'],
        'reports.fee_day_send' => ['en' => 'Send the day\'s invoices / receipts to students', 'ur' => 'رسیدیں طلبہ کو بھیجیں'],
        'reports.finance' => ['en' => 'Business reports (income, expenses, collection, profitability)', 'ur' => 'کاروباری رپورٹس'],
        'reports.builder' => ['en' => 'Run saved custom reports', 'ur' => 'محفوظ رپورٹس چلائیں'],
        'reports.builder_manage' => ['en' => 'Design custom reports', 'ur' => 'اپنی رپورٹ بنائیں'],
        'reminders.plan' => ['en' => 'See planned and sent fee reminders', 'ur' => 'یاد دہانیوں کا شیڈول'],
        'reminders.manage' => ['en' => 'Change reminder settings (branch, programme, student)', 'ur' => 'یاد دہانی کی ترتیبات'],
    ],

    'roles' => [
        'head_office_admin' => ['reports.matrix', 'reports.capacity', 'reports.fee_day', 'reports.fee_day_send', 'reports.finance', 'reports.builder', 'reports.builder_manage', 'reminders.plan', 'reminders.manage'],
        'branch_manager' => ['reports.matrix', 'reports.capacity', 'reports.fee_day', 'reports.fee_day_send', 'reports.finance', 'reports.builder', 'reports.builder_manage', 'reminders.plan', 'reminders.manage'],
        'accountant' => ['reports.matrix', 'reports.capacity', 'reports.fee_day', 'reports.fee_day_send', 'reports.finance', 'reports.builder', 'reminders.plan'],
        'receptionist' => ['reports.matrix', 'reports.capacity', 'reports.fee_day', 'reminders.plan'],
        'teacher' => ['reports.matrix'],
        'viewer' => ['reports.matrix', 'reports.capacity', 'reports.builder'],
    ],

    'nav' => [
        ['group' => 'overview', 'key' => 'timetable-matrix', 'label' => ['en' => 'Timetable & capacity', 'ur' => 'ٹائم ٹیبل اور گنجائش'], 'href' => '/reporting/matrix', 'icon' => 'schedule', 'permission' => 'reports.matrix', 'order' => 22],
        ['group' => 'overview', 'key' => 'business-reports', 'label' => ['en' => 'Business reports', 'ur' => 'کاروباری رپورٹس'], 'href' => '/reporting/business', 'icon' => 'books', 'permission' => 'reports.finance', 'order' => 24],
        ['group' => 'overview', 'key' => 'custom-reports', 'label' => ['en' => 'Custom reports', 'ur' => 'اپنی رپورٹس'], 'href' => '/reporting/builder', 'icon' => 'reports', 'permission' => 'reports.builder', 'order' => 26],
        ['group' => 'fees', 'key' => 'fee-day-print', 'label' => ['en' => 'Daily fee print', 'ur' => 'روزانہ فیس پرنٹ'], 'href' => '/reporting/fee-day', 'icon' => 'print', 'permission' => 'reports.fee_day', 'order' => 15],
        ['group' => 'messages', 'key' => 'reminder-plan', 'label' => ['en' => 'Fee reminders', 'ur' => 'فیس یاد دہانیاں'], 'href' => '/reporting/reminders', 'icon' => 'reminders', 'permission' => 'reminders.plan', 'order' => 25],
    ],
];
