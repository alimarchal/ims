<?php

/*
 | Student lifecycle: freeze / mark inactive / re-join / drop / complete an enrolment (with schedule, seats, invoices and
 | refunds handled in one transaction), the full student timeline, marks + dues history, the printable history report
 | and the lifecycle report (counts by status, who left, who came back). Guide: docs/guides/student-lifecycle.md.
 */
return [
    'label' => ['en' => 'Student lifecycle', 'ur' => 'طالب علم کا سفر'],

    'permissions' => [
        'lifecycle.manage' => ['en' => 'Freeze, mark inactive, re-join, drop or complete enrolments', 'ur' => 'داخلہ روکیں، غیر فعال، دوبارہ شامل، خارج یا مکمل کریں'],
        'lifecycle.view' => ['en' => 'Student lifecycle report (counts by status, left and returned)', 'ur' => 'طلبہ کی حالت کی رپورٹ'],
    ],

    'roles' => [
        'head_office_admin' => ['lifecycle.*'],
        'branch_manager' => ['lifecycle.*'],
        'receptionist' => ['lifecycle.manage', 'lifecycle.view'],
        'accountant' => ['lifecycle.view'],
        'viewer' => ['lifecycle.view'],
    ],

    'nav' => [
        ['group' => 'students', 'key' => 'lifecycle', 'label' => ['en' => 'Active, left & returned', 'ur' => 'فعال، غیر فعال اور واپس آنے والے'], 'href' => '/lifecycle', 'icon' => 'reports', 'permission' => 'lifecycle.view', 'order' => 35],
    ],
];
