<?php

/* Inquiries, appointments, marketing contacts and campaigns (docs/guides/crm.md). */
return [
    'label' => ['en' => 'Inquiries & marketing', 'ur' => 'انکوائری اور مارکیٹنگ'],

    'permissions' => [
        'crm.view' => ['en' => 'View inquiries and marketing contacts', 'ur' => 'انکوائریاں اور رابطے دیکھیں'],
        'crm.manage' => ['en' => 'Add and edit inquiries and contacts', 'ur' => 'انکوائریاں اور رابطے شامل / ترمیم کریں'],
        'crm.import' => ['en' => 'Import and export marketing contacts', 'ur' => 'رابطے امپورٹ / ایکسپورٹ کریں'],
        'crm.campaigns' => ['en' => 'Create and send campaigns', 'ur' => 'مہمات بنائیں اور بھیجیں'],
        'appointments.view' => ['en' => 'View appointments and the calendar', 'ur' => 'اپائنٹمنٹس دیکھیں'],
        'appointments.manage' => ['en' => 'Book and change appointments', 'ur' => 'اپائنٹمنٹس بنائیں / تبدیل کریں'],
    ],

    'roles' => [
        'owner' => ['*'],
        'head_office_admin' => ['crm.*', 'appointments.*'],
        'branch_manager' => ['crm.*', 'appointments.*'],
        'receptionist' => ['crm.view', 'crm.manage', 'appointments.view', 'appointments.manage'],
    ],

    'nav' => [
        ['group' => 'students', 'key' => 'crm-inquiries', 'label' => ['en' => 'Inquiries', 'ur' => 'انکوائریاں'], 'href' => '/crm/leads', 'icon' => 'inbox', 'permission' => 'crm.view', 'order' => 30],
        ['group' => 'students', 'key' => 'crm-appointments', 'label' => ['en' => 'Appointments', 'ur' => 'اپائنٹمنٹس'], 'href' => '/crm/appointments', 'icon' => 'schedule', 'permission' => 'appointments.view', 'order' => 40],
        ['group' => 'messages', 'key' => 'crm-campaigns', 'label' => ['en' => 'Campaigns', 'ur' => 'مہمات'], 'href' => '/crm/campaigns', 'icon' => 'reminders', 'permission' => 'crm.campaigns', 'order' => 60],
        ['group' => 'messages', 'key' => 'crm-contacts', 'label' => ['en' => 'Contacts', 'ur' => 'رابطے'], 'href' => '/crm/contacts', 'icon' => 'students', 'permission' => 'crm.view', 'order' => 70],
    ],
];
