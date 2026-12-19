<?php

/*
 | Students & admissions module manifest (see docs/design/backend-core.md).
 | Admission numbers use the core `admission` sequence (config/numbering.php).
 */
return [
    'label' => ['en' => 'Students', 'ur' => 'طلبہ'],

    'permissions' => [
        'students.view' => ['en' => 'View students and their profiles', 'ur' => 'طلبہ دیکھیں'],
        'students.create' => ['en' => 'Admit new students', 'ur' => 'نیا داخلہ'],
        'students.update' => ['en' => 'Edit students, contacts, guardians and status', 'ur' => 'طالب علم میں ترمیم'],
        'students.delete' => ['en' => 'Archive and restore students', 'ur' => 'طالب علم آرکائیو کریں'],
        'students.transfer' => ['en' => 'Transfer students to another branch', 'ur' => 'برانچ منتقلی'],
        'students.documents' => ['en' => 'View and upload student documents (CNIC images)', 'ur' => 'طالب علم کی دستاویزات'],
        'students.export' => ['en' => 'Export the student list (CSV)', 'ur' => 'طلبہ کی فہرست ایکسپورٹ'],
        'students.notes' => ['en' => 'Write official remarks on students', 'ur' => 'طالب علم پر نوٹس'],
    ],

    'roles' => [
        'head_office_admin' => ['students.*'],
        'branch_manager' => ['students.*'],
        'receptionist' => ['students.view', 'students.create', 'students.update', 'students.transfer', 'students.documents', 'students.notes'],
        'accountant' => ['students.view'],
        'teacher' => ['students.view'],
        'certificate_officer' => ['students.view'],
        'viewer' => ['students.view'],
    ],

    'nav' => [
        ['group' => 'students', 'key' => 'students', 'label' => ['en' => 'Students', 'ur' => 'طلبہ'], 'href' => '/students', 'icon' => 'students', 'permission' => 'students.view', 'order' => 10],
        ['group' => 'settings', 'key' => 'student-cards', 'label' => ['en' => 'Student ID cards', 'ur' => 'شناختی کارڈ'], 'href' => '/students/cards/settings', 'icon' => 'students', 'permission' => 'settings.manage', 'order' => 60],
        ['group' => 'students', 'key' => 'admission', 'label' => ['en' => 'New admission', 'ur' => 'نیا داخلہ'], 'href' => '/students/create', 'icon' => 'admission', 'permission' => 'students.create', 'order' => 20],
    ],
];
