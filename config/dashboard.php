<?php

return [

  
    'cache_seconds' => (int) env('DASHBOARD_CACHE_SECONDS', 0),

    'list_limit' => 6,

    'performance_days' => 30,

    
    'semantics' => [
        'tasks' => [
            'in_progress' => ['in_progress'],
            'blocked' => ['blocked'],
            'completed' => ['completed'],
            'review' => ['in_review', 'reviewed'],
        ],
        'projects' => [
            'at_risk' => ['at_risk'],
        ],
        'tickets' => [],
        'meetings' => [
            'scheduled' => ['scheduled'],
        ],
        'weekly_plans' => [
            'pending' => ['pending_approval'],
            'inactive' => ['draft', 'cancelled'],
        ],
        'weekly_commitments' => [
            'submitted' => ['submitted'],
            'approved' => ['approved'],
            'returned' => ['returned'],
            'missed' => ['missed'],
            'cancelled' => ['cancelled'],
        ],
    ],

];
