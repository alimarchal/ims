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

    // the menu entry moved to "Timetable & capacity" (/reporting/matrix, config/modules/reporting.php), which links here for period details
    'nav' => [],
];
