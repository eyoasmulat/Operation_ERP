<?php

return [

    'priorities' => ['low', 'medium', 'high', 'critical'],

    'severities' => ['low', 'medium', 'high', 'critical'],

    'statuses' => [
        'closed' => ['closed', 'cancelled'],
        'reason_required' => ['blocked', 'cancelled'],
        'open_blocker' => ['new', 'triaged', 'in_progress', 'blocked', 'reopened'],
        'resolved' => ['resolved', 'closed'],
        'sla_pausing' => ['waiting_customer'],
    ],

    /*
    | When a blocker ticket linked to a task moves into an open status, optionally
    | mark that task blocked. When the last open blocker for the task resolves,
    | optionally clear the task back to in_progress if it was blocked.
    */
    'blocker_sync_task_status' => true,

    'kinds' => ['issue', 'risk', 'blocker', 'request', 'other'],

    'likelihood' => ['low', 'medium', 'high'],

    'impact' => ['low', 'medium', 'high', 'critical'],

    'sla' => [
        'critical' => [
            'response_hours' => 1,
            'resolution_hours' => 4,
        ],
        'high' => [
            'response_hours' => 4,
            'resolution_hours' => 24,
        ],
        'medium' => [
            'response_hours' => 8,
            'resolution_hours' => 72,
        ],
        'low' => [
            'response_hours' => 24,
            'resolution_hours' => 120,
        ],
    ],

    'business_hours' => [
        'enabled' => false,
        'timezone' => 'Africa/Addis_Ababa',
        'workdays' => [1, 2, 3, 4, 5],
        'start' => '08:30',
        'end' => '17:30',
        'holidays' => [],
    ],

    'auto_close_resolved_after_days' => 5,

    'reopen_window_days' => 7,
];
