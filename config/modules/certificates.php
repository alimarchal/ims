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
        ['group' => 'academics', 'key' => 'marks', 'label' => ['en' => 'Marks', 'ur' => 'نمبر'], 'href' => '/marks', 'icon' => 'marks', 'permission' => 'marks.view', 'order' => 15],
        ['group' => 'academics', 'key' => 'attendance', 'label' => ['en' => 'Attendance', 'ur' => 'حاضری'], 'href' => '/attendance', 'icon' => 'attendance', 'permission' => 'attendance.mark', 'order' => 10],
        ['group' => 'students', 'key' => 'cert-eligible', 'label' => ['en' => 'Ready for certificate', 'ur' => 'سند کے اہل'], 'href' => '/certificates/eligible', 'icon' => 'certificates', 'permission' => 'certificates.issue', 'order' => 40],
        ['group' => 'students', 'key' => 'cert-issued', 'label' => ['en' => 'Issued certificates', 'ur' => 'جاری شدہ اسناد'], 'href' => '/certificates', 'icon' => 'certificates', 'permission' => 'certificates.view', 'order' => 50],
        ['group' => 'students', 'key' => 'cert-verify', 'label' => ['en' => 'Verify certificate', 'ur' => 'سند کی تصدیق'], 'href' => '/certificates/verify', 'icon' => 'verify', 'permission' => 'certificates.verify', 'order' => 60],
        ['group' => 'settings', 'key' => 'cert-settings', 'label' => ['en' => 'Certificate settings', 'ur' => 'سند کی ترتیبات'], 'href' => '/certificates/settings', 'icon' => 'config', 'permission' => 'certificates.settings', 'order' => 70],
    ],

    // one gapless serial series per special certificate type (TRN-26-000001 ...); the programme certificate keeps the core `certificate` series
    'numbering' => [
        'cert_training' => ['prefix' => 'TRN-{yy}-', 'padding' => 6, 'scope' => 'company', 'yearly' => true],
        'cert_workshop' => ['prefix' => 'WSH-{yy}-', 'padding' => 6, 'scope' => 'company', 'yearly' => true],
        'cert_seminar' => ['prefix' => 'SEM-{yy}-', 'padding' => 6, 'scope' => 'company', 'yearly' => true],
        'cert_internship' => ['prefix' => 'INT-{yy}-', 'padding' => 6, 'scope' => 'company', 'yearly' => true],
        'cert_participation' => ['prefix' => 'PRT-{yy}-', 'padding' => 6, 'scope' => 'company', 'yearly' => true],
        'cert_achievement' => ['prefix' => 'ACH-{yy}-', 'padding' => 6, 'scope' => 'company', 'yearly' => true],
        'cert_appreciation' => ['prefix' => 'APR-{yy}-', 'padding' => 6, 'scope' => 'company', 'yearly' => true],
        'cert_winner' => ['prefix' => 'WIN-{yy}-', 'padding' => 6, 'scope' => 'company', 'yearly' => true],
    ],
];
