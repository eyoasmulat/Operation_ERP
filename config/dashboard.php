<?php

return [

    /*
    | Seconds a user's computed dashboard may be reused. 0 = always live (default).
    | Metrics are never stored as counters; this only memoises one rendered payload per user and filter set.
    */
    'cache_seconds' => (int) env('DASHBOARD_CACHE_SECONDS', 0),

    // Rows shown in list panels (deadlines, my work, needs attention, activity, notifications).
    'list_limit' => 6,

    // Rolling window for the "completed" and on-time figures in the team performance panel.
    'performance_days' => 30,

    /*
    | Status keys that carry a meaning the dashboard needs beyond "closed". "Closed" itself always comes from
    | each module's own config (<module>.statuses.closed) so the dashboard and the list pages cannot disagree.
    */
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
