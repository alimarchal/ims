<?php

return [
    'version' => env('IMS_VERSION', '2.0.0-dev'),

    // storage/app/installed.json is written by `php artisan ims:install`; until then EnsureInstalled shows the install notice.
    'installed_marker' => storage_path('app/installed.json'),
    'installed' => env('IMS_INSTALLED'), // true/false forces the state (containers, CI); null = use the marker file

    'home' => '/dashboard',

    // Provision the accounting books right after an institute / branch is created (queued, after commit). The scheduled
    // `ims:accounting:provision --only-missing` heals anything missed. Tests switch it off for speed (phpunit.xml).
    // ims:backup (scheduled daily in routes/console/ops.php). Key for --encrypt: IMS_BACKUP_KEY, else APP_KEY.
    'backup' => [
        'pg_dump' => env('IMS_PG_DUMP', 'pg_dump'),
        'mysql_dump' => env('IMS_MYSQL_DUMP'), // null = find mariadb-dump / mysqldump
        'mysql_ssl_ca' => env('MYSQL_ATTR_SSL_CA'),
        'keep' => (int) env('IMS_BACKUP_KEEP', 14),
        'encrypt' => (bool) env('IMS_BACKUP_ENCRYPT', false),
        'key' => env('IMS_BACKUP_KEY'),
        'at' => env('IMS_BACKUP_AT', '02:10'),
    ],

    'accounting' => [
        'auto_provision' => (bool) env('IMS_ACCOUNTING_AUTO_PROVISION', true),
    ],

    // First institute and owner of `migrate:fresh --seed --empty` / `ims:fresh --empty` (Database\Seeders\EmptySetupSeeder).
    // No password = a random temporary one is printed. 'empty' is switched on by the command, never here.
    'setup' => [
        'empty' => false,
        'company' => env('IMS_SETUP_COMPANY'),
        'short_name' => env('IMS_SETUP_SHORT_NAME'),
        'city' => env('IMS_SETUP_CITY'),
        'branch_name' => env('IMS_SETUP_BRANCH_NAME'),
        'branch_code' => env('IMS_SETUP_BRANCH_CODE'),
        'owner_name' => env('IMS_SETUP_OWNER_NAME'),
        'owner_email' => env('IMS_SETUP_OWNER_EMAIL'),
        'owner_password' => env('IMS_SETUP_OWNER_PASSWORD'),
    ],

    'security' => [
        'csp_mode' => env('IMS_CSP_MODE'), // off | report-only | enforce (default: enforce in production, report-only elsewhere)
        'hsts' => env('IMS_HSTS', true),
        'login_max_attempts' => (int) env('IMS_LOGIN_MAX_ATTEMPTS', 5),
        'password_min_length' => (int) env('IMS_PASSWORD_MIN', 8),
        // seconds in which an identical repeat of a write (same user, URL and body) replays the first result; 0 = off
        'duplicate_window' => (int) env('IMS_DUPLICATE_WINDOW', 15),
    ],

    // Fixed onboarding defaults (Pakistan oriented); each company may change them in Settings.
    'defaults' => [
        'currency' => 'PKR',
        'timezone' => 'Asia/Karachi',
        'country' => 'PK',
        'locale' => 'en',
        'settings' => [
            'calendar.weekly_off_days' => [0],          // 0 = Sunday (ISO-8601 day numbers would be 7; we use PHP's w: 0..6)
            'locale.currency' => 'PKR',
            'locale.timezone' => 'Asia/Karachi',
            'locale.date_format' => 'd-m-Y',
            'locale.default_language' => 'en',
            'finance.fiscal_year_start_month' => 7,      // July (Pakistan fiscal year)
            'billing.manual_discount_enabled' => true,   // typed-in discount at enrolment (besides the discount schemes)
            'billing.manual_discount_max_percent' => 100, // highest manual discount, percent of the fee
            'billing.holiday_moves_due' => true,         // a holiday added later moves fee dates with the courses
            'billing.holiday_returns_due' => true,       // ... and removing it brings them back
            'security.password_max_age_days' => 0,       // 0 = never expires
            'security.two_factor_required' => false,
        ],
    ],
];
