<?php

return [

    /** The 1-5 scale used for every rating. */
    'rating_labels' => [
        1 => 'Needs improvement',
        2 => 'Below expectations',
        3 => 'Meets expectations',
        4 => 'Exceeds expectations',
        5 => 'Outstanding',
    ],

    /**
     * What a manager must weigh and write down before a manager assessment can be submitted (SRS 15).
     * Task counts alone never decide a rating: nothing in this module computes or suggests one.
     */
    'consideration_factors' => [
        'agreed_targets' => 'Agreed targets: progress against the objectives that were agreed',
        'complexity' => 'Work complexity: how difficult or large the work was',
        'quality' => 'Quality: standard of the output, rework and review outcomes',
        'scope_changes' => 'Approved scope changes: changes that moved the goalposts (write "none" if there were none)',
        'context' => 'Relevant context: absences, dependencies, support given, circumstances',
    ],

    'min_consideration_chars' => 20,

    /** Requested peer feedback hides the giver from the employee (reviewer and HR still see it). */
    'anonymous_peer_feedback' => true,

    /** Weights of one employee's agreed goals inside one cycle may not add up to more than this. */
    'goal_weight_limit' => 100,

    /** Work items that may be attached as evidence once they are approved/completed. */
    'evidence_sources' => ['task', 'project_deliverable', 'weekly_commitment', 'ticket', 'training_record'],

    /** Rating distributions are hidden for groups smaller than this, so one person's rating cannot be inferred. */
    'min_distribution_group' => 3,

    'report_export_max_rows' => (int) env('PERFORMANCE_REPORT_EXPORT_MAX_ROWS', 5000),
];
