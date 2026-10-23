<?php

return [
    /*
    | Currencies people can pick on opportunities. The default must be one of these.
    | Tunable from System settings → CRM.
    */
    'currencies' => ['USD', 'EUR', 'GBP', 'ETB'],

    'default_currency' => env('CRM_DEFAULT_CURRENCY', 'USD'),

    'reminders' => [
        // Notify the assignee this many hours BEFORE the follow-up is due (0 = when it falls due).
        'lead_hours' => (int) env('CRM_REMINDER_LEAD_HOURS', 0),

        // Escalate to the record owner when a follow-up is still open this many hours AFTER it was due.
        'escalate_after_hours' => (int) env('CRM_ESCALATE_AFTER_HOURS', 24),

        // 'database' needs the notifications table. Add 'mail' for email.
        'channels' => array_values(array_filter(explode(',', (string) env('CRM_REMINDER_CHANNELS', 'database')))),
    ],
];
