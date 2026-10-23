<?php

/*
| Recipient role keys used in default_recipients / available_recipients:
| assignee, owner, reporter, reviewer, requester, reporting_manager, project_leads, plan_reviewers
*/

return [

    'events' => [
        'task.assigned' => [
            'label' => 'New task assignment',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['assignee'],
            'available_recipients' => ['assignee', 'owner'],
        ],
        'task.due_soon' => [
            'label' => 'Upcoming task deadline',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['assignee', 'owner'],
            'available_recipients' => ['assignee', 'owner'],
        ],
        'task.overdue' => [
            'label' => 'Overdue task',
            'critical' => true,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['assignee', 'owner'],
            'available_recipients' => ['assignee', 'owner'],
        ],
        'task.blocked' => [
            'label' => 'Task blocked',
            'critical' => true,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['assignee', 'owner'],
            'available_recipients' => ['assignee', 'owner'],
        ],
        'ticket.assigned' => [
            'label' => 'Ticket assigned / ownership changed',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['owner'],
            'available_recipients' => ['owner', 'reporter', 'reviewer'],
        ],
        'ticket.critical' => [
            'label' => 'Critical ticket',
            'critical' => true,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['owner', 'reporter', 'reviewer'],
            'available_recipients' => ['owner', 'reporter', 'reviewer'],
        ],
        'ticket.blocked' => [
            'label' => 'Ticket blocked',
            'critical' => true,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['owner', 'reporter'],
            'available_recipients' => ['owner', 'reporter', 'reviewer'],
        ],
        'project.at_risk' => [
            'label' => 'Project at risk or on hold',
            'critical' => true,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['project_leads'],
            'available_recipients' => ['project_leads'],
        ],
        'approval.leave' => [
            'label' => 'Leave awaiting approval',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['reporting_manager'],
            'available_recipients' => ['reporting_manager'],
        ],
        'leave.decided' => [
            'label' => 'Leave approved or rejected',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['requester'],
            'available_recipients' => ['requester', 'reporting_manager'],
        ],
        'approval.attendance_correction' => [
            'label' => 'Attendance correction awaiting review',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['reporting_manager'],
            'available_recipients' => ['reporting_manager'],
        ],
        'approval.scope_change' => [
            'label' => 'Project scope change awaiting approval',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['project_leads'],
            'available_recipients' => ['project_leads'],
        ],
        'approval.weekly_commitment' => [
            'label' => 'Weekly commitment awaiting review',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['plan_reviewers'],
            'available_recipients' => ['plan_reviewers'],
        ],
        'approval.weekly_plan' => [
            'label' => 'Weekly plan awaiting approval',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['plan_reviewers'],
            'available_recipients' => ['plan_reviewers'],
        ],
        'approval.weekly_report' => [
            'label' => 'Weekly report awaiting review',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['plan_reviewers'],
            'available_recipients' => ['plan_reviewers', 'reviewer'],
        ],
        'deliverable.awaiting_review' => [
            'label' => 'Deliverable awaiting review',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['project_leads'],
            'available_recipients' => ['project_leads'],
        ],
        'weekly.missed_submission' => [
            'label' => 'Missed weekly submission',
            'critical' => true,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['assignee', 'owner', 'plan_reviewers'],
            'available_recipients' => ['assignee', 'owner', 'plan_reviewers'],
        ],
        'meeting.reminder' => [
            'label' => 'Meeting reminder',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['assignee'],
            'available_recipients' => ['assignee', 'owner'],
        ],
        'meeting.action_outstanding' => [
            'label' => 'Outstanding meeting action',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['assignee'],
            'available_recipients' => ['assignee'],
        ],
        'crm.follow_up.due' => [
            'label' => 'CRM follow-up due',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['assignee'],
            'available_recipients' => ['assignee', 'owner'],
        ],
        'crm.follow_up.escalated' => [
            'label' => 'CRM follow-up overdue escalation',
            'critical' => true,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['owner'],
            'available_recipients' => ['owner'],
        ],
        'document.expiry' => [
            'label' => 'Document or training expiry',
            'critical' => true,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['requester', 'reporting_manager'],
            'available_recipients' => ['requester', 'reporting_manager'],
        ],
        'employee.created' => [
            'label' => 'New employee record created',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['reporting_manager'],
            'available_recipients' => ['reporting_manager'],
        ],
        'access.granted' => [
            'label' => 'Access granted (role, permission, or share)',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['subject'],
            'available_recipients' => ['subject'],
        ],
        'access.revoked' => [
            'label' => 'Access revoked or denied',
            'critical' => false,
            'channels' => ['database', 'mail'],
            'default_recipients' => ['subject'],
            'available_recipients' => ['subject'],
        ],
        'escalation' => [
            'label' => 'Escalation',
            'critical' => true,
            'channels' => ['database', 'mail'],
            'default_recipients' => [],
            'available_recipients' => [],
        ],
    ],

    'recipient_labels' => [
        'assignee' => 'Assignee / owner of the work item',
        'owner' => 'Record owner',
        'reporter' => 'Reporter',
        'reviewer' => 'Reviewer',
        'requester' => 'Requester / employee (their login)',
        'reporting_manager' => 'Reporting manager',
        'project_leads' => 'Project owner and lead',
        'plan_reviewers' => 'Weekly plan reviewer (or owner)',
        'subject' => 'The person whose access changed',
    ],

    'reminders' => [
        'task_due_soon_days' => (int) env('NOTIFICATION_TASK_DUE_SOON_DAYS', 3),
        'meeting_within_hours' => (int) env('NOTIFICATION_MEETING_WITHIN_HOURS', 24),
        'document_expiry_days' => (int) env('NOTIFICATION_DOCUMENT_EXPIRY_DAYS', 30),
        'action_item_due_soon_days' => (int) env('NOTIFICATION_ACTION_ITEM_DUE_SOON_DAYS', 3),
    ],

    'channels' => ['database', 'mail'],

];
