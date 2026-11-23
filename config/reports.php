<?php

/*
 * Reporting module settings.
 *
 * Status keys below are the ONLY place where the reports learn what "closed", "delivered" or
 * "done" means for modules whose statuses are not stored in the shared `statuses` table.
 * Run `php artisan reports:check` after changing the workflow of any of those modules.
 */

return [
    // Rows shown per table on screen / per table in a CSV export. Longer tables are cut and flagged.
    'row_limit' => 500,
    'export_row_limit' => 10000,

    // Upper bound of records read for in-memory aggregation (averages, on-time rates...).
    'aggregate_limit' => 50000,

    // "Due soon" window, in days.
    'due_soon_days' => 7,

    // Employee workload: hours a person can plan per week and the utilisation thresholds.
    'capacity_hours_per_week' => 40,
    'workload_thresholds' => [
        'under' => 0.5,       // below 50 % of capacity
        'high' => 0.9,        // from 90 %
        'overloaded' => 1.1,  // from 110 %
    ],

    'ticket' => [
        'closed' => ['resolved', 'closed', 'cancelled'],
        'high_severity' => ['high', 'critical'],
    ],

    'commitment' => [
        'delivered' => ['approved', 'completed', 'accepted'],
        'missed' => ['missed'],
        'carried' => ['carried_over', 'carried'],
        // Neither delivered nor missed, but no longer expected (not counted as open work).
        'inactive' => ['cancelled', 'carried_over', 'carried'],
    ],

    'meeting_action' => [
        'closed' => ['done', 'completed', 'closed', 'cancelled'],
    ],

    'milestone' => [
        'closed' => ['completed', 'cancelled'],
    ],

    'deliverable' => [
        'done' => ['delivered', 'accepted'],
    ],

    'risk' => [
        'closed' => ['closed', 'resolved', 'mitigated'],
        'high_score' => 15, // probability x impact
    ],

    // HR
    'training_expiry_days' => 60,
];
