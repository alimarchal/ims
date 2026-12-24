<?php

/*
 | Today desk: daily fee collection, coming schedule, promise-to-pay (see docs/guides/today-desk.md).
 | Money comes from the billing tables (invoices, payments); this module only adds `fee_promises` and reads the rest.
 */
return [
    'label' => ['en' => 'Today desk', 'ur' => 'آج کا ڈیسک'],

    'permissions' => [
        'collections.view' => ['en' => 'See the Today desk and the coming collection schedule', 'ur' => 'آج کا ڈیسک اور آئندہ وصولیاں دیکھیں'],
        'collections.remind' => ['en' => 'Send fee reminders from the Today desk', 'ur' => 'ٹوڈے ڈیسک سے فیس کی یاد دہانی بھیجیں'],
        'collections.promise' => ['en' => 'Record "will pay on" promises', 'ur' => 'ادائیگی کا وعدہ درج کریں'],
    ],

    'roles' => [
        'head_office_admin' => ['collections.*'],
        'branch_manager' => ['collections.*'],
        'receptionist' => ['collections.view', 'collections.remind', 'collections.promise'],
        'accountant' => ['collections.view', 'collections.remind', 'collections.promise'],
        'viewer' => ['collections.view'],
    ],

    'nav' => [
        ['group' => 'fees', 'key' => 'today_desk', 'label' => ['en' => 'Today: fees to collect', 'ur' => 'آج: وصولی کی فیس'], 'href' => '/collections', 'icon' => 'tasks', 'permission' => 'collections.view', 'order' => 0],
    ],
];
