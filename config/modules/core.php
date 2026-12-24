<?php

/*
 | Module manifest (see docs/design/backend-core.md). Every module ships one of these files:
 |  - permissions: 'module.action' => ['en' => label, 'ur' => label]  (or a plain list of names)
 |  - roles: default grants per global role; '*' = every permission, 'users.*' = every users.* permission
 |  - nav: menu entries, grouped by one of the NavBuilder groups, filtered by 'permission'
 |  - groups (optional): label/order overrides for nav groups
 |  - numbering (optional): extra NumberSequenceService types
 */
return [
    'label' => ['en' => 'Administration', 'ur' => 'انتظامیہ'],

    'permissions' => [
        'users.view' => ['en' => 'View users', 'ur' => 'صارفین دیکھیں'],
        'users.create' => ['en' => 'Create users', 'ur' => 'صارف بنائیں'],
        'users.update' => ['en' => 'Edit users, reset passwords, activate/deactivate', 'ur' => 'صارف میں ترمیم'],
        'users.manage_access' => ['en' => 'Assign roles, branches and per-user permissions', 'ur' => 'صارف کے اختیارات'],
        'roles.view' => ['en' => 'View roles and permissions', 'ur' => 'کردار دیکھیں'],
        'roles.manage' => ['en' => 'Create custom roles and change role permissions', 'ur' => 'کردار بنائیں اور ان کے اختیارات بدلیں'],
        'branches.view' => ['en' => 'View branches', 'ur' => 'برانچیں دیکھیں'],
        'branches.create' => ['en' => 'Create branches', 'ur' => 'برانچ بنائیں'],
        'branches.update' => ['en' => 'Edit branches', 'ur' => 'برانچ میں ترمیم'],
        'branches.view_all' => ['en' => 'Work across all branches (head office)', 'ur' => 'تمام برانچیں'],
        'company.manage' => ['en' => 'Edit institute profile and branding', 'ur' => 'ادارے کی پروفائل'],
        'settings.manage' => ['en' => 'Change settings', 'ur' => 'ترتیبات'],
        'audit.view' => ['en' => 'View audit log', 'ur' => 'آڈٹ لاگ'],
    ],

    'roles' => [
        'owner' => ['*'],
        'super_admin' => ['*'],
        'head_office_admin' => ['users.*', 'roles.view', 'branches.*', 'settings.manage', 'audit.view'],
        'branch_manager' => ['users.view', 'users.create', 'users.update', 'roles.view', 'branches.view', 'audit.view'],
        'accountant' => ['branches.view'],
        'receptionist' => ['branches.view'],
        'teacher' => [],
        'certificate_officer' => ['branches.view'],
        'viewer' => ['branches.view'],
    ],

    'nav' => [
        // group 'settings', in the order of the settings hub: institute, people, how things work (other modules: 60-85), history
        ['group' => 'settings', 'key' => 'settings-hub', 'label' => ['en' => 'All settings', 'ur' => 'تمام ترتیبات'], 'href' => '/admin/setup', 'icon' => 'hub', 'permission' => ['settings.manage', 'company.manage', 'users.view'], 'order' => 5],
        ['group' => 'settings', 'key' => 'company', 'label' => ['en' => 'Institute', 'ur' => 'ادارہ'], 'href' => '/admin/company', 'icon' => 'institute', 'permission' => 'company.manage', 'order' => 10],
        // a branch list is only useful to people who manage branches (the branch switcher already shows the user's branches)
        ['group' => 'settings', 'key' => 'branches', 'label' => ['en' => 'Branches', 'ur' => 'برانچیں'], 'href' => '/admin/branches', 'icon' => 'branches', 'permission' => ['branches.create', 'branches.update'], 'order' => 20],
        ['group' => 'settings', 'key' => 'users', 'label' => ['en' => 'Users', 'ur' => 'صارفین'], 'href' => '/admin/users', 'icon' => 'users', 'permission' => 'users.view', 'order' => 30],
        ['group' => 'settings', 'key' => 'roles', 'label' => ['en' => 'Roles & permissions', 'ur' => 'کردار اور اختیارات'], 'href' => '/admin/roles', 'icon' => 'roles', 'permission' => 'roles.view', 'order' => 35],
        ['group' => 'settings', 'key' => 'settings', 'label' => ['en' => 'General settings', 'ur' => 'عمومی ترتیبات'], 'href' => '/admin/settings', 'icon' => 'settings', 'permission' => 'settings.manage', 'order' => 50],
        ['group' => 'settings', 'key' => 'lists', 'label' => ['en' => 'Form lists', 'ur' => 'فارم کی فہرستیں'], 'href' => '/admin/lists', 'icon' => 'lists', 'permission' => 'settings.manage', 'order' => 55],
        ['group' => 'settings', 'key' => 'audit', 'label' => ['en' => 'Audit log', 'ur' => 'آڈٹ لاگ'], 'href' => '/admin/audit', 'icon' => 'audit', 'permission' => 'audit.view', 'order' => 90],
    ],

    /*
     | Landing page after sign-in, per role (first role of the user that is listed wins). A user without access to that page lands
     | on the dashboard, else on their first menu item (NavBuilder::landing).
     */
    'landing' => [
        'teacher' => '/teaching',
        'certificate_officer' => '/certificates/eligible',
        'receptionist' => '/collections',
        'accountant' => '/collections',
    ],
];
