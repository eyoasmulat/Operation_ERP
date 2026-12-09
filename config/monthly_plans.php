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
        'returned' => ['in_progress', 'submitted', 'cancelled'],
        'approved' => [],
        'missed' => [],
        'cancelled' => [],
    ],

    /*
    | Linked-task honesty: approving a commitment while its task is still open is refused
    | when enabled. The show page also surfaces a "task already closed — ready to submit" hint.
    */
    'task_link' => [
        'block_approve_while_task_open' => true,
    ],

    /*
    | Capacity is never a hardcoded weekly hours number. Each plan stores its own
    | capacity_hours_per_assignee (nullable). When null, capacity checks and overload
    | warnings are skipped. When set, estimated_hours on commitments are summed per assignee.
    */
    'capacity' => [
        'warn_on_plan_submit_when_over' => true,
        'hard_block_on_plan_submit_when_over' => false,
    ],

    // Allow adding commitments on an active plan (amendment_note required).
    'mid_week_amendments' => true,

    // Optional mid-week progress check-in (percent + note) without full submit.
    'check_in' => true,

    'evidence' => [
        'max_kb' => 5120,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
        // When true, submitting always needs a short note (even without a file requirement).
        'require_submission_notes' => true,
        // Reviewer must acknowledge evidence was reviewed before approve (when evidence exists or is required).
        'require_evidence_acknowledged_on_approve' => true,
    ],

];
