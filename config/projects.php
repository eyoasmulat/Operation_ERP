<?php

return [

    'statuses' => [
        'completed' => 'completed',

        'closed' => ['completed', 'cancelled'],
        'reason_required' => ['at_risk', 'on_hold', 'cancelled'],

        // Moving into these needs every depended-on project to be completed (same idea as tasks).
        'gated_by_dependencies' => ['active', 'completed'],
    ],

    'priorities' => ['low', 'medium', 'high', 'critical'],

    'visibility' => ['unit', 'restricted'],

    'reporting_frequencies' => ['none', 'weekly', 'biweekly', 'monthly'],

    'require_closed_milestones_to_complete' => true,

    // Completing a project needs every deliverable accepted (pending/delivered block finish).
    'require_accepted_deliverables_to_complete' => true,

    'milestones' => [
        // Completing a milestone is refused while linked open tasks remain.
        'block_complete_with_open_tasks' => true,
        // When the last linked task closes, mark the milestone completed automatically.
        'auto_complete_when_linked_tasks_closed' => true,
    ],

    'risks' => [
        'categories' => ['schedule', 'budget', 'scope', 'resources', 'technical', 'compliance', 'external', 'other'],
        // 1 (very low) to 5 (very high) for probability and impact; score = probability x impact.
        'scale' => [1, 5],
    ],

    'scope_changes' => [
        // The person who raised a scope change may not approve it. Switch on only for very small teams.
        'allow_self_approval' => false,
    ],

    'documents' => [
        'max_kb' => 5120,

        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
    ],

];
