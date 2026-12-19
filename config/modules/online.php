<?php

/* Public pages for marketing: online registration, appointment booking, course list, campaign links (docs/guides/public-pages.md). */
return [
    'label' => ['en' => 'Online registrations & public pages', 'ur' => 'آن لائن رجسٹریشن اور پبلک صفحات'],

    'permissions' => [
        'online.view' => ['en' => 'See online registrations and bookings', 'ur' => 'آن لائن رجسٹریشن اور بکنگ دیکھیں'],
        'online.review' => ['en' => 'Edit, approve and reject online registrations', 'ur' => 'آن لائن رجسٹریشن میں ترمیم، منظوری اور مسترد'],
        'online.settings' => ['en' => 'Public page settings and campaign links', 'ur' => 'پبلک صفحات کی ترتیبات اور مہم لنکس'],
    ],

    'roles' => [
        'owner' => ['*'],
        'head_office_admin' => ['online.*'],
        'branch_manager' => ['online.*'],
        'receptionist' => ['online.view', 'online.review'],
    ],

    'nav' => [
        ['group' => 'students', 'key' => 'online-inbox', 'label' => ['en' => 'Online registrations', 'ur' => 'آن لائن رجسٹریشن'], 'href' => '/online', 'icon' => 'inbox', 'permission' => 'online.view', 'order' => 35],
        ['group' => 'messages', 'key' => 'online-links', 'label' => ['en' => 'Campaign links', 'ur' => 'مہم لنکس'], 'href' => '/online/links', 'icon' => 'reminders', 'permission' => 'online.settings', 'order' => 65],
        ['group' => 'settings', 'key' => 'online-settings', 'label' => ['en' => 'Public pages', 'ur' => 'پبلک صفحات'], 'href' => '/online/settings', 'icon' => 'settings', 'permission' => 'online.settings', 'order' => 80],
    ],
];
