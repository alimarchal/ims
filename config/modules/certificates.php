<?php

/*
 | Module manifest: Assessment (marks + attendance) and Certificates (eligibility, issuing, public verification).
 | Docs: docs/guides/certificates.md, docs/certificates.md (engine).
 */
return [
    'label' => ['en' => 'Assessment & certificates', 'ur' => 'امتحان اور اسناد'],

    'permissions' => [
        'marks.view' => ['en' => 'View marks and results', 'ur' => 'نمبر اور نتائج دیکھیں'],
        'marks.enter' => ['en' => 'Enter marks', 'ur' => 'نمبر درج کریں'],
        'marks.any_teacher' => ['en' => 'Work on every teacher\'s classes (not only own)', 'ur' => 'تمام اساتذہ کی کلاسیں'],
        'attendance.mark' => ['en' => 'Mark attendance', 'ur' => 'حاضری لگائیں'],
        'certificates.view' => ['en' => 'View issued certificates', 'ur' => 'جاری شدہ اسناد دیکھیں'],
        'certificates.issue' => ['en' => 'Issue, print and reissue certificates', 'ur' => 'اسناد جاری اور پرنٹ کریں'],
        'certificates.revoke' => ['en' => 'Revoke certificates', 'ur' => 'اسناد منسوخ کریں'],
        'certificates.settings' => ['en' => 'Certificate templates, signers, logo and rules', 'ur' => 'سند کی ترتیبات'],
        'certificates.verify' => ['en' => 'Verify certificates (staff page)', 'ur' => 'اسناد کی تصدیق'],
    ],

    'roles' => [
        'owner' => ['*'],
        'head_office_admin' => ['certificates.*', 'marks.*', 'attendance.*'],
        'branch_manager' => ['certificates.*', 'marks.*', 'attendance.*'],
        'certificate_officer' => ['certificates.*', 'marks.*', 'attendance.*'],
        'receptionist' => ['certificates.view', 'certificates.verify', 'marks.view', 'marks.enter', 'marks.any_teacher', 'attendance.mark'],
        'teacher' => ['marks.view', 'marks.enter', 'attendance.mark'],
        'viewer' => ['certificates.view'],
    ],

    'nav' => [
        ['group' => 'academics', 'key' => 'marks', 'label' => ['en' => 'Marks', 'ur' => 'نمبر'], 'href' => '/marks', 'icon' => 'tasks', 'permission' => 'marks.view', 'order' => 60],
        ['group' => 'academics', 'key' => 'attendance', 'label' => ['en' => 'Attendance', 'ur' => 'حاضری'], 'href' => '/attendance', 'icon' => 'calendar', 'permission' => 'attendance.mark', 'order' => 61],
        ['group' => 'academics', 'key' => 'cert-eligible', 'label' => ['en' => 'Ready for certificate', 'ur' => 'سند کے اہل'], 'href' => '/certificates/eligible', 'icon' => 'certificates', 'permission' => 'certificates.issue', 'order' => 70],
        ['group' => 'academics', 'key' => 'cert-issued', 'label' => ['en' => 'Issued certificates', 'ur' => 'جاری شدہ اسناد'], 'href' => '/certificates', 'icon' => 'certificates', 'permission' => 'certificates.view', 'order' => 71],
        ['group' => 'academics', 'key' => 'cert-verify', 'label' => ['en' => 'Verify certificate', 'ur' => 'سند کی تصدیق'], 'href' => '/certificates/verify', 'icon' => 'verify', 'permission' => 'certificates.verify', 'order' => 72],
        ['group' => 'settings', 'key' => 'cert-settings', 'label' => ['en' => 'Certificate settings', 'ur' => 'سند کی ترتیبات'], 'href' => '/certificates/settings', 'icon' => 'config', 'permission' => 'certificates.settings', 'order' => 70],
    ],
];
