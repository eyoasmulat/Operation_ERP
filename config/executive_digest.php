<?php

return [
    'sections' => [
        'operations' => 'Operations & active projects',
        'finance' => 'Finance pulse',
        'revenue' => 'Revenue vs. team targets',
        'approvals' => 'Pending approvals',
    ],
    'defaults' => [
        'enabled' => false,
        'send_at' => '08:00:00',
        'sections' => ['operations', 'finance', 'revenue', 'approvals'],
        'thresholds' => [
            'cost_center_budget_percent' => 80,
            'escalation_pending_hours' => 24,
        ],
        'recipient_role_ids' => [],
        'recipient_user_ids' => [],
    ],
];
