<?php

return [

    'timezone' => env('HR_TIMEZONE', 'Africa/Addis_Ababa'),

    'working_days' => [1, 2, 3, 4, 5],

    'attendance' => [
        'statuses' => ['present', 'late', 'half_day', 'remote', 'absent'],

        /*
         * Used ONCE, when the default work schedule row is first created (php artisan db:seed
         * --class=WorkScheduleSeeder). They are not read by any attendance calculation: after setup
         * the database is the only source of working hours.
         *
         * Working hours are a company decision, so there are no built-in values. Leave these unset and
         * the default schedule is created as "requires configuration"; an administrator then fills it in
         * under Attendance > Work schedules. Set all three only if the hours are already approved.
         * The timezone and working days come from the shared company settings above.
         */
        'default_schedule' => [
            'name' => env('HR_DEFAULT_SCHEDULE_NAME', 'Default schedule'),
            'start_time' => env('HR_DEFAULT_WORK_START'),
            'end_time' => env('HR_DEFAULT_WORK_END'),
            'grace_minutes' => env('HR_DEFAULT_GRACE_MINUTES'),
        ],
    ],

    'leave' => [
        'max_backdate_days' => 7,

        'max_request_days' => 366,

        'attachment_max_kb' => 5120,

        'attachment_mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
    ],

];
