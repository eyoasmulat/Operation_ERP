<?php

return [
    /*
    | Currencies people can pick on opportunities. The default must be one of these.
    | Tunable from System settings → CRM.
    */
    'currencies' => ['USD', 'EUR', 'GBP', 'ETB', 'KES', 'AED', 'SAR', 'CNY', 'INR', 'ZAR', 'CAD', 'AUD', 'CHF', 'JPY'],

    'default_currency' => env('CRM_DEFAULT_CURRENCY', 'ETB'),

    'documents' => [
        'max_kb' => (int) env('CRM_DOCUMENT_MAX_KB', 10240),
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx'],
    ],

    'sla' => [
        'first_response_target_minutes' => (int) env('CRM_LEAD_FIRST_RESPONSE_TARGET_MINUTES', 60),
        'follow_up_default_due_days' => (int) env('CRM_FOLLOW_UP_DEFAULT_DUE_DAYS', 2),
        'stale_lead_threshold_days' => (int) env('CRM_STALE_LEAD_THRESHOLD_DAYS', 14),
    ],

    'qualification_required_fields' => ['email', 'company_name'],

    'reminders' => [
        // Notify the assignee this many hours BEFORE the follow-up is due (0 = when it falls due).
        'lead_hours' => (int) env('CRM_REMINDER_LEAD_HOURS', 0),

        // Escalate to the record owner when a follow-up is still open this many hours AFTER it was due.
        'escalate_after_hours' => (int) env('CRM_ESCALATE_AFTER_HOURS', 24),

        // 'database' needs the notifications table. Add 'mail' for email.
        'channels' => array_values(array_filter(explode(',', (string) env('CRM_REMINDER_CHANNELS', 'database')))),
    ],
];
