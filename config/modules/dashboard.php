<?php

/*
 | Dashboard, reports and global search (module "dashboard", see docs/guides/dashboard.md).
 | `search.groups` maps each search group to the permissions that unlock it (ANY of them). Groups whose permission does not exist
 | yet (module not installed) are simply never returned.
 */
return [
    'label' => ['en' => 'Dashboard and reports', 'ur' => 'ڈیش بورڈ اور رپورٹس'],

    'permissions' => [
        'dashboard.view' => ['en' => 'View the dashboard', 'ur' => 'ڈیش بورڈ دیکھیں'],
        'reports.view' => ['en' => 'View reports', 'ur' => 'رپورٹس دیکھیں'],
        'reports.export' => ['en' => 'Export and print reports', 'ur' => 'رپورٹس برآمد اور پرنٹ کریں'],
        'reports.branch_comparison' => ['en' => 'Compare branches (head office)', 'ur' => 'برانچوں کا موازنہ'],
        'search.use' => ['en' => 'Use global search', 'ur' => 'عمومی تلاش'],
    ],

    'roles' => [
        'head_office_admin' => ['dashboard.view', 'reports.view', 'reports.export', 'reports.branch_comparison', 'search.use'],
        'branch_manager' => ['dashboard.view', 'reports.view', 'reports.export', 'search.use'],
        'accountant' => ['dashboard.view', 'reports.view', 'reports.export', 'search.use'],
        'receptionist' => ['dashboard.view', 'search.use'],
        'teacher' => ['dashboard.view', 'search.use'],
        'certificate_officer' => ['dashboard.view', 'search.use'],
        'viewer' => ['dashboard.view', 'reports.view', 'search.use'],
    ],

    'nav' => [
        ['group' => 'overview', 'key' => 'dashboard', 'label' => ['en' => 'Dashboard', 'ur' => 'ڈیش بورڈ'], 'href' => '/dashboard', 'icon' => 'dashboard', 'permission' => 'dashboard.view', 'order' => 10],
        ['group' => 'overview', 'key' => 'reports', 'label' => ['en' => 'Reports', 'ur' => 'رپورٹس'], 'href' => '/reports', 'icon' => 'reports', 'permission' => 'reports.view', 'order' => 20],
    ],

    'cache_seconds' => 60,

    'search' => [
        'limit' => 8,
        'min_length' => 2,
        'groups' => [
            'students' => ['students.view'],
            'invoices' => ['invoices.view'],
            'receipts' => ['payments.view', 'receipts.view'],
            'certificates' => ['certificates.view'],
        ],
    ],

    /** Optional AI insights card: shown only when this class exists and `enabled()` is true (see App\Services\Dashboard\AiInsights). */
    'ai_provider' => 'App\\Services\\Messaging\\Ai\\InsightWriter',
];
