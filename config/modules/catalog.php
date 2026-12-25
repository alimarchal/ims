<?php

/*
 | Catalog, fees and calendar module manifest (academics setup, annual calendar, effective-dated fees, fee revision wizard).
 | Permissions: catalog.* (courses, programs, pace plans, rooms, slots), calendar.*, fees.* (view, rates, revise, discounts).
 */
return [
    'label' => ['en' => 'Catalog, fees & calendar', 'ur' => 'کورسز، فیس اور کیلنڈر'],

    'permissions' => [
        'catalog.view' => ['en' => 'View courses, programs, rooms and slots', 'ur' => 'کورسز، پروگرام اور کمرے دیکھیں'],
        'catalog.manage' => ['en' => 'Manage courses, programs, pace plans, rooms and slots', 'ur' => 'کورسز، پروگرام اور کمرے منظم کریں'],
        'calendar.view' => ['en' => 'View the academic calendar and holidays', 'ur' => 'کیلنڈر اور چھٹیاں دیکھیں'],
        'calendar.manage' => ['en' => 'Add, edit and delete holidays and weekly off days', 'ur' => 'چھٹیاں اور ہفتہ وار تعطیل منظم کریں'],
        'fees.view' => ['en' => 'View fee rates, discounts and the price list', 'ur' => 'فیس، رعایت اور قیمت نامہ دیکھیں'],
        'fees.rates.manage' => ['en' => 'Add and change fee types, fee rates and late-fee rules', 'ur' => 'فیس کی اقسام، ریٹ اور لیٹ فیس منظم کریں'],
        'fees.revise' => ['en' => 'Run the fee revision wizard and undo a revision', 'ur' => 'فیس میں نظرثانی اور اس کی واپسی'],
        'fees.discounts.manage' => ['en' => 'Manage discount schemes and coupons', 'ur' => 'رعایتی اسکیمیں اور کوپن منظم کریں'],
    ],

    'roles' => [
        'owner' => ['*'],
        'super_admin' => ['*'],
        'head_office_admin' => ['catalog.*', 'calendar.*', 'fees.*'],
        'branch_manager' => ['catalog.view', 'calendar.view', 'calendar.manage', 'fees.view'],
        'accountant' => ['fees.view'],
        'receptionist' => ['catalog.view', 'calendar.view', 'fees.view'],
        'teacher' => ['catalog.view', 'calendar.view'],
        'certificate_officer' => ['catalog.view'],
        'viewer' => ['catalog.view', 'calendar.view', 'fees.view'],
    ],

    'nav' => [
        ['group' => 'academics', 'key' => 'setup', 'label' => ['en' => 'Setup checklist', 'ur' => 'سیٹ اپ چیک لسٹ'], 'href' => '/academics', 'icon' => 'tasks', 'permission' => 'catalog.manage', 'order' => 90],
        ['group' => 'academics', 'key' => 'courses', 'label' => ['en' => 'Courses', 'ur' => 'کورسز'], 'href' => '/academics/courses', 'icon' => 'courses', 'permission' => 'catalog.view', 'order' => 30],
        ['group' => 'academics', 'key' => 'programs', 'label' => ['en' => 'Programs', 'ur' => 'پروگرام'], 'href' => '/academics/programs', 'icon' => 'programs', 'permission' => 'catalog.manage', 'order' => 40],
        ['group' => 'academics', 'key' => 'pace-plans', 'label' => ['en' => 'Pace plans', 'ur' => 'رفتار کے پلان'], 'href' => '/academics/pace-plans', 'icon' => 'schedule', 'permission' => 'catalog.manage', 'order' => 50],
        ['group' => 'academics', 'key' => 'rooms', 'label' => ['en' => 'Rooms & slots', 'ur' => 'کمرے اور اوقات'], 'href' => '/academics/rooms', 'icon' => 'rooms', 'permission' => 'catalog.manage', 'order' => 60],
        ['group' => 'academics', 'key' => 'import', 'label' => ['en' => 'Import / export', 'ur' => 'امپورٹ / ایکسپورٹ'], 'href' => '/academics/import', 'icon' => 'templates', 'permission' => 'catalog.manage', 'order' => 70],
        ['group' => 'academics', 'key' => 'calendar', 'label' => ['en' => 'Calendar', 'ur' => 'کیلنڈر'], 'href' => '/calendar', 'icon' => 'calendar', 'permission' => 'calendar.view', 'order' => 20],
        ['group' => 'fees', 'key' => 'fee-rates', 'label' => ['en' => 'Set fee rates', 'ur' => 'فیس کے ریٹ مقرر کریں'], 'href' => '/fees/rates', 'icon' => 'fee_rates', 'permission' => 'fees.view', 'order' => 11],
        ['group' => 'fees', 'key' => 'fee-revisions', 'label' => ['en' => 'Fee increase / change', 'ur' => 'فیس میں اضافہ / تبدیلی'], 'href' => '/fees/revisions', 'icon' => 'revisions', 'permission' => 'fees.revise', 'order' => 14],
        ['group' => 'fees', 'key' => 'discounts', 'label' => ['en' => 'Discount schemes', 'ur' => 'رعایتی اسکیمیں'], 'href' => '/fees/discounts', 'icon' => 'discounts', 'permission' => 'fees.discounts.manage', 'order' => 13],
        ['group' => 'fees', 'key' => 'fee-types', 'label' => ['en' => 'Fee types & late fees', 'ur' => 'فیس کی اقسام اور لیٹ فیس'], 'href' => '/fees/types', 'icon' => 'config', 'permission' => 'fees.rates.manage', 'order' => 12],
        ['group' => 'fees', 'key' => 'price-list', 'label' => ['en' => 'Price list', 'ur' => 'قیمت نامہ'], 'href' => '/fees/price-list', 'icon' => 'print', 'permission' => 'fees.view', 'order' => 10],
    ],
];
