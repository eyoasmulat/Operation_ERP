<?php

return [
    'telegram' => [
        'enabled' => (bool) env('TELEGRAM_ENABLED', false),
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        'api_base' => rtrim((string) env('TELEGRAM_API_BASE', 'https://api.telegram.org'), '/'),
        'proxy' => env('TELEGRAM_PROXY'),
        'force_ipv4' => (bool) env('TELEGRAM_FORCE_IPV4', true),
        'timeout_seconds' => (int) env('TELEGRAM_TIMEOUT_SECONDS', 10),
        'link_token_ttl_minutes' => 15,
    ],

    'whatsapp' => [
        'enabled' => (bool) env('WHATSAPP_ENABLED', false),
        'send_mode' => (string) env('WHATSAPP_SEND_MODE', 'template'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'api_version' => (string) env('WHATSAPP_API_VERSION', 'v21.0'),
        'api_base' => rtrim((string) env('WHATSAPP_API_BASE', 'https://graph.facebook.com'), '/'),
        'task_digest_template' => (string) env('WHATSAPP_TASK_DIGEST_TEMPLATE', 'daily_employee_briefing'),
        'alert_template' => (string) env('WHATSAPP_ALERT_TEMPLATE', 'erp_operational_alert'),
        'language_code' => (string) env('WHATSAPP_LANGUAGE_CODE', 'en_US'),
        'timeout_seconds' => (int) env('WHATSAPP_TIMEOUT_SECONDS', 10),
    ],

    'morning_briefing' => [
        'send_at' => (string) env('MORNING_BRIEFING_SEND_AT', '07:30'),
        'max_items_per_section' => 5,
    ],
];
