<?php

return [

    'priorities' => ['low', 'medium', 'high', 'critical'],

    'statuses' => [
        'closed' => ['closed', 'cancelled'],
        'editable' => ['draft'],
        'reason_required' => ['cancelled'],
    ],

    'commitment_statuses' => [
        'planned', 'in_progress', 'submitted', 'approved', 'returned', 'missed', 'cancelled',
    ],

    'commitment_terminal' => ['approved', 'missed', 'cancelled'],

    'commitment_transitions' => [
        'planned' => ['in_progress', 'cancelled'],
        'in_progress' => ['submitted', 'missed', 'cancelled'],
        'submitted' => ['approved', 'returned'],
        'returned' => ['in_progress', 'cancelled'],
        'approved' => [],
        'missed' => [],
        'cancelled' => [],
    ],

    'evidence' => [
        'max_kb' => 5120,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
    ],

];
