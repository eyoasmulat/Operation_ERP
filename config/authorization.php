<?php

return [

    'initial_administrator_role' => 'Company Administrator',

    'password_min_length' => 12,

    'login_max_attempts' => 5,

    'login_lockout_seconds' => 60,

    'baseline' => [
        'employees.view',
    ],

    'scoped_modules' => [
        'tickets',
        'timesheets',
        'meetings',
        'weekly_plans',
        'documents',
        'performance',
        'projects',
        'tasks',
        'meeting_notes',
        'crm_leads',
        'crm_contacts',
        'crm-organizations',
        'crm_customers',
        'crm_opportunities',
        'crm_activities',
        'crm_campaigns',
        'crm_segments',
        'employees',
        'own_organizational_units',
        'own_employees',
        'own_roles',
    ],

    'ceilings' => [
        'employees' => [
            'view' => 'employees.view',
            'strict' => [],
        ],
        'own_organizational_units' => [
            'view' => 'own_organizational_units.view',
            'strict' => ['own_organizational_units.create', 'own_organizational_units.update'],
        ],
        'own_employees' => [
            'view' => 'own_employees.view',
            'strict' => [],
        ],
        'own_roles' => [
            'view' => 'own_roles.view',
            'strict' => ['own_roles.create', 'own_roles.assign'],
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
