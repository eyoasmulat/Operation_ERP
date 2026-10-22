<?php

return [

    'statuses' => [
        'completed' => 'completed',

        'closed' => ['completed', 'cancelled'],
        'reason_required' => ['at_risk', 'on_hold', 'cancelled'],
    ],

    'priorities' => ['low', 'medium', 'high', 'critical'],

    'visibility' => ['unit', 'restricted'],

    'reporting_frequencies' => ['none', 'weekly', 'biweekly', 'monthly'],

    'require_closed_milestones_to_complete' => true,

    'documents' => [
        'max_kb' => 5120,

        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
    ],

];
