<?php

return [

    /*
    | Seconds a user's computed dashboard may be reused. 0 = always live (default).
    | Metrics are never stored as counters; this only memoises one rendered payload per user and filter set.
    */
    'cache_seconds' => (int) env('DASHBOARD_CACHE_SECONDS', 0),

    // Seconds between automatic background dashboard refreshes when the tab is active.
    'poll_seconds' => max(5, (int) env('DASHBOARD_POLL_SECONDS', 10)),

    // Rows shown in list panels (deadlines, my work, needs attention, activity, notifications).
    'list_limit' => (int) env('DASHBOARD_LIST_LIMIT', 5),

    // Number of metrics displayed before the "More metrics" section.
    'featured_metric_count' => (int) env('DASHBOARD_FEATURED_METRIC_COUNT', 5),

    // Weekly buckets in the KPI card sparklines. Each bucket covers seven days.
    'trend_weeks' => max(2, (int) env('DASHBOARD_TREND_WEEKS', 8)),

    // Rolling window for the "completed" and on-time figures in the team performance panel.
    'performance_days' => (int) env('DASHBOARD_PERFORMANCE_DAYS', 30),

    // Maximum departments displayed in the team performance panel.
    'performance_unit_limit' => (int) env('DASHBOARD_PERFORMANCE_UNIT_LIMIT', 10),

    // Rates below this percentage are highlighted as needing attention.
    'on_time_warning_threshold' => (int) env('DASHBOARD_ON_TIME_WARNING_THRESHOLD', 80),

    // Maximum departments offered in the dashboard department filter.
    'unit_options_limit' => (int) env('DASHBOARD_UNIT_OPTIONS_LIMIT', 300),

    // Starting order for users who have not saved a personal or company dashboard layout.
    'default_widget_order' => [
        'tasks.active',
        'tasks.overdue',
        'tasks.in_progress',
        'tasks.completed',
        'tasks.blocked',
        'tasks.due_soon',
        'tasks.awaiting_review',
        'projects.active',
        'projects.at_risk',
        'tickets.open',
        'tickets.critical',
        'tickets.overdue',
        'crm.new_leads',
        'crm.leads_qualified',
        'crm.opportunities_open',
        'crm.followups_open',
        'crm.followups_overdue',
        'hr.employees_active',
        'hr.leave_pending',
        'meetings.scheduled',
        'meetings.actions_open',
        'documents.awaiting_review',
        'documents.expiring',
        'panel.approvals',
        'panel.my_work',
        'panel.deadlines',
        'panel.attention',
        'panel.crm_recent_leads',
        'panel.crm_followups',
        'panel.hr_pending_leaves',
        'panel.notifications',
        'panel.activity',
        'panel.chart_tasks',
        'panel.chart_tickets',
        'panel.chart_weekly',
        'panel.team_performance',
    ],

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
