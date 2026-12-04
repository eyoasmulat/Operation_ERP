<?php

return [

    'initial_administrator_role' => 'Company Administrator',

    'password_min_length' => 12,

    'login_max_attempts' => 5,

    'login_lockout_seconds' => 60,

    'baseline' => [
        'employees.view',
    ],

    'scoped_modules' => ['projects', 'tasks', 'meeting_notes', 'employees'],

    'ceilings' => [
        'employees' => [
            'view' => 'employees.view',
            'strict' => [],
        ],
        'projects' => [
            'view' => 'projects.view',
            'strict' => ['projects.manage_access', 'projects.approve_status', 'projects.approve_scope'],
        ],
        'tasks' => [
            'view' => 'tasks.view',
            'strict' => ['tasks.approve'],
        ],
        'meeting_notes' => [
            'view' => 'meeting_notes.view',
            'strict' => ['meeting_notes.update', 'meeting_notes.delete'],
        ],
    ],
];
