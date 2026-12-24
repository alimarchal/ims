<?php

/*
 | Enrolment, scheduling & billing module manifest (see docs/design/backend-core.md).
 | Numbers: core `invoice`, `receipt`, `refund` sequences (config/numbering.php), per branch and year.
 */
return [
    'label' => ['en' => 'Enrolment & billing', 'ur' => 'اندراج اور بلنگ'],

    'permissions' => [
        'enrollments.view' => ['en' => 'View enrolments and schedules', 'ur' => 'اندراج دیکھیں'],
        'enrollments.create' => ['en' => 'Enrol students in programs', 'ur' => 'طالب علم کا اندراج'],
        'enrollments.approve_discount' => ['en' => 'Grant discounts that need approval', 'ur' => 'منظوری والی رعایت دیں'],
        'schedule.view' => ['en' => 'View class schedules', 'ur' => 'کلاس شیڈول دیکھیں'],
        'schedule.shift' => ['en' => 'Shift a student schedule', 'ur' => 'شیڈول آگے کریں'],
        'invoices.view' => ['en' => 'View invoices', 'ur' => 'انوائس دیکھیں'],
        'invoices.create' => ['en' => 'Edit scheduled invoices and issue them early', 'ur' => 'انوائس بنائیں / ترمیم'],
        'invoices.void' => ['en' => 'Void invoices, waive late fees, change due dates', 'ur' => 'انوائس منسوخ کریں، لیٹ فیس معاف کریں، آخری تاریخ بدلیں'],
        'payments.view' => ['en' => 'View receipts', 'ur' => 'رسیدیں دیکھیں'],
        'payments.collect' => ['en' => 'Collect fees (issue receipts)', 'ur' => 'فیس وصول کریں'],
        'payments.void' => ['en' => 'Void receipts and refunds', 'ur' => 'رسید اور رقم واپسی منسوخ کریں'],
        'payments.refund' => ['en' => 'Refund advances', 'ur' => 'رقم واپس کریں'],
        'cashbook.view' => ['en' => 'View the day book', 'ur' => 'روزنامچہ دیکھیں'],
        'cashbook.close' => ['en' => 'Close the cash book of a day', 'ur' => 'دن کا کیش بند کریں'],
        'cashbook.reopen' => ['en' => 'Open a closed day again', 'ur' => 'بند دن دوبارہ کھولیں'],
    ],

    'roles' => [
        'head_office_admin' => ['enrollments.*', 'schedule.*', 'invoices.*', 'payments.*', 'cashbook.*'],
        'branch_manager' => ['enrollments.*', 'schedule.*', 'invoices.*', 'payments.*', 'cashbook.*'],
        'receptionist' => ['enrollments.view', 'enrollments.create', 'schedule.view', 'invoices.view', 'invoices.create', 'payments.view', 'payments.collect', 'cashbook.view'],
        'accountant' => ['enrollments.view', 'schedule.view', 'invoices.view', 'invoices.void', 'payments.view', 'payments.void', 'payments.refund', 'cashbook.view', 'cashbook.close'],
        'teacher' => ['schedule.view'],
        'certificate_officer' => ['enrollments.view'],
        'viewer' => ['enrollments.view', 'schedule.view', 'invoices.view', 'payments.view', 'cashbook.view'],
    ],

    'nav' => [
        ['group' => 'students', 'key' => 'enrollments', 'label' => ['en' => 'Enrolments', 'ur' => 'اندراج'], 'href' => '/enrollments', 'icon' => 'enrollments', 'permission' => 'enrollments.view', 'order' => 30],
        ['group' => 'fees', 'key' => 'collect', 'label' => ['en' => 'Collect fee', 'ur' => 'فیس وصولی'], 'href' => '/payments/collect', 'icon' => 'payments', 'permission' => 'payments.collect', 'order' => 1],
        ['group' => 'fees', 'key' => 'invoices', 'label' => ['en' => 'Fee invoices', 'ur' => 'فیس انوائسز'], 'href' => '/invoices', 'icon' => 'invoices', 'permission' => 'invoices.view', 'order' => 3],
        ['group' => 'fees', 'key' => 'receipts', 'label' => ['en' => 'Receipts', 'ur' => 'رسیدیں'], 'href' => '/payments', 'icon' => 'receipts', 'permission' => 'payments.view', 'order' => 2],
        ['group' => 'fees', 'key' => 'defaulters', 'label' => ['en' => 'Defaulters', 'ur' => 'نادہندگان'], 'href' => '/billing/defaulters', 'icon' => 'defaulters', 'permission' => 'invoices.view', 'order' => 4],
        ['group' => 'fees', 'key' => 'daybook', 'label' => ['en' => 'Day cash book', 'ur' => 'روزانہ کیش بک'], 'href' => '/cashbook', 'icon' => 'books', 'permission' => 'cashbook.view', 'order' => 6],
    ],
];
