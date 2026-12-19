<?php

/* Messaging & automation module manifest (docs/design/backend-core.md). */
return [
    'label' => ['en' => 'Messages', 'ur' => 'پیغامات'],

    'permissions' => [
        'messages.view' => ['en' => 'View messages', 'ur' => 'پیغامات دیکھیں'],
        'messages.send' => ['en' => 'Send messages and announcements', 'ur' => 'پیغامات بھیجیں'],
        'messages.settings' => ['en' => 'Messaging provider settings', 'ur' => 'پیغام رسانی کی ترتیبات'],
        'messages.templates' => ['en' => 'Edit message templates', 'ur' => 'پیغام کے سانچے'],
        'messages.rules' => ['en' => 'Edit reminder rules', 'ur' => 'یاد دہانی کے اصول'],
        'ai.use' => ['en' => 'Use AI drafting and insights', 'ur' => 'اے آئی معاون استعمال کریں'],
    ],

    'roles' => [
        'owner' => ['*'],
        'branch_manager' => ['messages.*', 'ai.use'],
        'head_office_admin' => ['messages.*', 'ai.use'],
        'receptionist' => ['messages.view', 'messages.send'],
        'accountant' => ['messages.view'],
    ],

    'nav' => [
        ['group' => 'messages', 'key' => 'messages', 'label' => ['en' => 'Messages', 'ur' => 'پیغامات'], 'href' => '/messages', 'icon' => 'messages', 'permission' => 'messages.view', 'order' => 10],
        ['group' => 'messages', 'key' => 'messages-compose', 'label' => ['en' => 'New message', 'ur' => 'نیا پیغام'], 'href' => '/messages/compose', 'icon' => 'mail', 'permission' => 'messages.send', 'order' => 20],
        ['group' => 'messages', 'key' => 'messages-templates', 'label' => ['en' => 'Templates', 'ur' => 'سانچے'], 'href' => '/messages/templates', 'icon' => 'tasks', 'permission' => 'messages.templates', 'order' => 30],
        ['group' => 'messages', 'key' => 'messages-rules', 'label' => ['en' => 'Reminder rules', 'ur' => 'یاد دہانی کے اصول'], 'href' => '/messages/rules', 'icon' => 'notifications', 'permission' => 'messages.rules', 'order' => 40],
        ['group' => 'messages', 'key' => 'messages-settings', 'label' => ['en' => 'Providers', 'ur' => 'فراہم کنندگان'], 'href' => '/messages/settings', 'icon' => 'settings', 'permission' => 'messages.settings', 'order' => 50],
    ],
];
