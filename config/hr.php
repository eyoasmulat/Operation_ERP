<?php

return [

    /*
    |--------------------------------------------------------------------------
    | HR Timezone
    |--------------------------------------------------------------------------
    */

    'timezone' => env('HR_TIMEZONE', 'Africa/Addis_Ababa'),

    /*
    |--------------------------------------------------------------------------
    | Working Days
    |--------------------------------------------------------------------------
    */

    'working_days' => [1, 2, 3, 4, 5],

    /*
    |--------------------------------------------------------------------------
    | Reporting Manager
    |--------------------------------------------------------------------------
    */

    'reporting_manager_mode' => 'manual',

    /*
    |--------------------------------------------------------------------------
    | Attendance Configuration
    |--------------------------------------------------------------------------
    */

    'attendance' => [

        // Attendance statuses are maintained in Settings > Lookups.
        // Keep these values synchronized with attendance_statuses.
        'statuses' => [
            'new',
            'late',
        ],

        'default_schedule' => [
            'name' => env(
                'HR_DEFAULT_SCHEDULE_NAME',
                'Default schedule'
            ),

            'start_time' => env('HR_DEFAULT_WORK_START'),

            'end_time' => env('HR_DEFAULT_WORK_END'),

            'grace_minutes' => env('HR_DEFAULT_GRACE_MINUTES'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Leave Configuration
    |--------------------------------------------------------------------------
    */

    'leave' => [

        'max_backdate_days' => 7,

        'max_request_days' => 366,

        'attachment_max_kb' => 5120,

        'attachment_mimes' => [
            'pdf',
            'jpg',
            'jpeg',
            'png',
            'webp',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | HR Documents Configuration
    |--------------------------------------------------------------------------
    */

    'documents' => [

        'max_kb' => 5120,

        'mimes' => [
            'pdf',
            'jpg',
            'jpeg',
            'png',
            'webp',
            'doc',
            'docx',
        ],

    ],

];
