<?php

return [

    'timezone' => env('HR_TIMEZONE', 'Africa/Addis_Ababa'),

    'working_days' => [1, 2, 3, 4, 5],

    'attendance' => [
        'work_start' => '08:30',
        'late_grace_minutes' => 15,

        'statuses' => ['present', 'late', 'half_day', 'remote', 'absent'],
    ],

    'leave' => [
        'max_backdate_days' => 7,

        'max_request_days' => 366,
    ],

];
