<?php

/*
| Messaging providers. Everything is read from .env; secrets are never stored in the database and never shown in the UI.
| Without any keys the system still works fully offline: e-mail uses the configured Laravel mailer (log by default), WhatsApp uses
| the wa.me click-to-chat link and SMS uses the log driver. See docs/guides/messaging.md.
*/
return [
    'whatsapp' => [
        /* link = wa.me click-to-chat (offline, staff press Send) | cloud = Meta WhatsApp Cloud API (needs the keys) */
        'mode' => env('WHATSAPP_MODE', 'link'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v22.0'),
        'base_url' => env('WHATSAPP_BASE_URL', 'https://graph.facebook.com'),
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 15),
        'template_language' => ['en' => env('WHATSAPP_TEMPLATE_LANGUAGE_EN', 'en'), 'ur' => env('WHATSAPP_TEMPLATE_LANGUAGE_UR', 'ur')],
        'opt_out_keywords' => ['STOP', 'STOPALL', 'STOP ALL', 'UNSUBSCRIBE', 'OPTOUT', 'OPT OUT', 'CANCEL', 'بند', 'بند کریں'],
        'opt_in_keywords' => ['START', 'UNSTOP', 'SUBSCRIBE', 'شروع'],
    ],

    'sms' => [
        /* log (nothing leaves the machine) | http (generic gateway) */
        'driver' => env('SMS_DRIVER', 'log'),
        'sender' => env('SMS_SENDER'),
        'http' => [
            'url' => env('SMS_HTTP_URL'),
            'method' => strtoupper((string) env('SMS_HTTP_METHOD', 'POST')),
            /* json | form | query */
            'body_format' => env('SMS_HTTP_BODY_FORMAT', 'json'),
            /* placeholders: {to} (+923001234567) {to_digits} {to_national} {message} {sender} */
            'body' => env('SMS_HTTP_BODY', '{"to":"{to}","message":"{message}","sender":"{sender}"}'),
            /* JSON object, e.g. {"Authorization":"Bearer xxx"} */
            'headers' => env('SMS_HTTP_HEADERS'),
            'timeout' => (int) env('SMS_HTTP_TIMEOUT', 10),
            'success_status' => env('SMS_HTTP_SUCCESS_STATUS', '200-299'),
            'message_id_path' => env('SMS_HTTP_MESSAGE_ID_PATH'),
        ],
    ],

    /* DeepSeek (OpenAI-compatible chat completions). Optional: without a key the AI features are hidden. */
    'ai' => [
        'driver' => env('AI_DRIVER', 'deepseek'),
        'api_key' => env('DEEPSEEK_API_KEY'),
        'base_url' => env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'),
        'model' => env('DEEPSEEK_MODEL', 'deepseek-chat'),
        'timeout' => (int) env('DEEPSEEK_TIMEOUT', 25),
        'max_tokens' => 600,
        /* hard budget per company and day (a company setting can lower it, never raise it above this) */
        'daily_calls' => (int) env('AI_DAILY_CALLS', 50),
        'max_prompt_chars' => 4000,
    ],

    'dispatch' => [
        'batch' => 100,
        'max_attempts' => 5,
        /* minutes to wait before attempt 2, 3, 4 ... */
        'backoff_minutes' => [2, 10, 60, 360],
        'retention_days' => 400,
    ],

    'defaults' => [
        'channels' => ['whatsapp', 'email'],
        'quiet_hours' => ['start' => '21:00', 'end' => '08:00'],
        'daily_cap' => 1000,
    ],
];
