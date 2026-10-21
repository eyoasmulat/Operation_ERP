<?php

return [

    'statuses' => [
        'completed' => 'completed',
        'cancelled' => 'cancelled',

        // Finished tasks are read-only until reopened by a status change.
        'closed' => ['completed', 'cancelled'],

        // Moving a task to one of these needs a written reason.
        'reason_required' => ['blocked', 'cancelled'],

        // A task cannot move into these while a task it depends on is not completed.
        'gated_by_dependencies' => ['in_progress', 'completed'],
    ],

    'review' => [
        'status' => 'in_review',
        'approve' => ['completed'],
        'return' => ['in_progress', 'todo'],
        'require_reviewer_to_submit' => true,
    ],

    // Submitting or completing a task after its deadline needs a written delay reason.
    'require_delay_reason_when_late' => true,

    'priorities' => ['low', 'medium', 'high', 'critical'],

    // A task counts as "due soon" this many days before its deadline.
    'due_soon_days' => 3,

    // A project cannot be completed while one of its tasks is still open.
    'require_closed_tasks_to_complete_project' => true,

    'attachments' => [
        'max_kb' => 5120,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
    ],

];
