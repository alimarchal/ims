<?php

/*
 | Teacher-wise reports: students per teacher and slot, timetable grid, load, unassigned classes, room occupancy.
 | A user who is only a teacher sees only their own classes (enforced by App\Services\Reports\Teachers\TeacherReports).
 */
return [
    'label' => ['en' => 'Teacher reports', 'ur' => 'اساتذہ کی رپورٹس'],

    'permissions' => [
        'reports.teacher' => ['en' => 'Teacher-wise reports (teachers: own classes only)', 'ur' => 'استاد وار رپورٹس'],
    ],

    'roles' => [
        'head_office_admin' => ['reports.teacher'],
        'branch_manager' => ['reports.teacher'],
        'accountant' => ['reports.teacher'],
        'teacher' => ['reports.teacher'],
    ],

    'nav' => [
        ['group' => 'overview', 'key' => 'teacher-reports', 'label' => ['en' => 'Teacher reports', 'ur' => 'اساتذہ کی رپورٹس'], 'href' => '/teacher-reports', 'icon' => 'reports', 'permission' => 'reports.teacher', 'order' => 25],
    ],
];
