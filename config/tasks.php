<?php

return [

    'statuses' => [
        'completed' => 'completed',
        'cancelled' => 'cancelled',

        // Finished tasks are read-only until reopened by a status change.
        'closed' => ['completed', 'cancelled'],

        // Moving a task to one of these needs a written reason.
        'reason_required' => ['blocked', 'cancelled', 'rejected'],

        // A task cannot move into these while a task it depends on is not completed.
        'gated_by_dependencies' => ['in_progress', 'completed'],
    ],

    'review' => [
        // Submitted -> Reviewed -> Completed (approved). Rejected sends the work back with a reason.
        'status' => 'in_review',
        'reviewed' => 'reviewed',
        'rejected' => 'rejected',
        'approve' => ['completed'],
        'return' => ['in_progress', 'todo'],
        'require_reviewer_to_submit' => true,
    ],

    // Moving a finished (completed / cancelled) task back to an open status needs a written reason.
    'reopen_requires_reason' => true,

    'subtasks' => [
        // A task with subtasks cannot be completed until every subtask is completed or cancelled.
        'block_complete_with_open_subtasks' => true,
        // Levels of nesting, counting the top-level task: 3 = task > subtask > sub-subtask.
        'max_depth' => 3,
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
