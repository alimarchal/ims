<?php

/*
 | Teacher portal ("My classes"): a teacher's own classes, today's attendance, marks entry, pending work, student history
 | (contacts and fee status only when allowed), own timetable and payslips. Per-teacher switches are kept as per-user
 | permission overrides (user_permission_overrides), so the normal permission checks enforce them everywhere.
 */
return [
    'label' => ['en' => 'Teacher portal', 'ur' => 'اساتذہ پورٹل'],

    'permissions' => [
        'teaching.portal' => ['en' => 'Teacher portal: my classes and pending work', 'ur' => 'میری کلاسیں'],
        'teaching.contacts' => ['en' => 'Teachers: see phone numbers of their own students', 'ur' => 'اپنے طلبہ کے فون نمبر دیکھیں'],
        'teaching.fees' => ['en' => 'Teachers: see the fee status of their own students', 'ur' => 'اپنے طلبہ کی فیس کی حالت دیکھیں'],
        'teaching.manage' => ['en' => 'Set what each teacher may do', 'ur' => 'اساتذہ کے اختیارات طے کریں'],
    ],

    'roles' => [
        'head_office_admin' => ['teaching.manage'],
        'branch_manager' => ['teaching.manage'],
        'teacher' => ['teaching.portal', 'teaching.contacts'],
    ],

    'nav' => [
        ['group' => 'academics', 'key' => 'my-classes', 'label' => ['en' => 'My classes', 'ur' => 'میری کلاسیں'], 'href' => '/teaching', 'icon' => 'academics', 'permission' => 'teaching.portal', 'order' => 1],
        ['group' => 'settings', 'key' => 'teacher-permissions', 'label' => ['en' => 'Teacher permissions', 'ur' => 'اساتذہ کے اختیارات'], 'href' => '/teaching/permissions', 'icon' => 'roles', 'permission' => 'teaching.manage', 'order' => 40],
    ],
];
