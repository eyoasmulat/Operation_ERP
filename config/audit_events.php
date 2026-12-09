<?php

return [

    // auth
    'auth.login' => ['module' => 'auth', 'label' => 'Signed in', 'severity' => 'info', 'sensitive' => false, 'retention' => 'access_noise'],
    'auth.logout' => ['module' => 'auth', 'label' => 'Signed out', 'severity' => 'info', 'sensitive' => false, 'retention' => 'access_noise'],
    'auth.login_failed' => ['module' => 'auth', 'label' => 'Failed sign-in attempt', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'security'],
    'auth.lockout' => ['module' => 'auth', 'label' => 'Sign-in locked out', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'security'],
    'auth.password_reset_requested' => ['module' => 'auth', 'label' => 'Password reset requested', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'auth.password_reset_completed' => ['module' => 'auth', 'label' => 'Password reset completed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'auth.password_changed' => ['module' => 'auth', 'label' => 'Password changed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'auth.email_verified' => ['module' => 'auth', 'label' => 'Email verified', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],

    // account
    'account.invited' => ['module' => 'account', 'label' => 'Invited', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'account.invitation_accepted' => ['module' => 'account', 'label' => 'Invitation accepted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'account.deactivated' => ['module' => 'account', 'label' => 'Deactivated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'account.reactivated' => ['module' => 'account', 'label' => 'Reactivated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'account.password_reset' => ['module' => 'account', 'label' => 'Password reset', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],

    // unit
    'unit.created' => ['module' => 'unit', 'label' => 'Created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'unit.moved' => ['module' => 'unit', 'label' => 'Moved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'unit.updated' => ['module' => 'unit', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'unit.lead_changed' => ['module' => 'unit', 'label' => 'Lead changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'unit.deactivated' => ['module' => 'unit', 'label' => 'Deactivated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'unit.activated' => ['module' => 'unit', 'label' => 'Activated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'unit.member_added' => ['module' => 'unit', 'label' => 'Member added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'unit.member_roles_updated' => ['module' => 'unit', 'label' => 'Member roles updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'unit.primary_unit_assigned' => ['module' => 'unit', 'label' => 'Primary unit assigned', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'unit.member_removed' => ['module' => 'unit', 'label' => 'Member removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'unit.member_moved' => ['module' => 'unit', 'label' => 'Member moved to child unit', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],

    // cross_unit_access
    'cross_unit_access.created' => ['module' => 'cross_unit_access', 'label' => 'Created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'cross_unit_access.revoked' => ['module' => 'cross_unit_access', 'label' => 'Revoked', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],

    // resource_share
    'resource_share.created' => ['module' => 'resource_share', 'label' => 'Created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'resource_share.revoked' => ['module' => 'resource_share', 'label' => 'Revoked', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],

    // grant
    'grant.revoked' => ['module' => 'grant', 'label' => 'Revoked', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'grant.allow_created' => ['module' => 'grant', 'label' => 'Allow created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'grant.deny_created' => ['module' => 'grant', 'label' => 'Deny created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'grant.expired' => ['module' => 'grant', 'label' => 'Expired', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],

    // role
    'role.created' => ['module' => 'role', 'label' => 'Created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'role.updated' => ['module' => 'role', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'role.activated' => ['module' => 'role', 'label' => 'Activated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'role.deactivated' => ['module' => 'role', 'label' => 'Deactivated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'role.duplicated' => ['module' => 'role', 'label' => 'Duplicated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'role.permissions_changed' => ['module' => 'role', 'label' => 'Permissions changed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'role.deleted' => ['module' => 'role', 'label' => 'Role deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'security'],

    // user
    'user.roles_changed' => ['module' => 'user', 'label' => 'Roles changed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'user.created' => ['module' => 'user', 'label' => 'User created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'user.updated' => ['module' => 'user', 'label' => 'User updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'user.deleted' => ['module' => 'user', 'label' => 'User deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'security'],

    // unit_role
    'unit_role.created' => ['module' => 'unit_role', 'label' => 'Created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'unit_role.revoked' => ['module' => 'unit_role', 'label' => 'Revoked', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],

    // attendance
    'attendance.correction_requested' => ['module' => 'attendance', 'label' => 'Correction requested', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.correction_approved' => ['module' => 'attendance', 'label' => 'Correction approved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.correction_rejected' => ['module' => 'attendance', 'label' => 'Correction rejected', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.correction_cancelled' => ['module' => 'attendance', 'label' => 'Correction cancelled', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.record_created' => ['module' => 'attendance', 'label' => 'Record created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.record_corrected' => ['module' => 'attendance', 'label' => 'Record corrected', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.schedule_created' => ['module' => 'attendance', 'label' => 'Schedule created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.schedule_updated' => ['module' => 'attendance', 'label' => 'Schedule updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.schedule_activated' => ['module' => 'attendance', 'label' => 'Schedule activated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.schedule_deactivated' => ['module' => 'attendance', 'label' => 'Schedule deactivated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.schedule_assigned' => ['module' => 'attendance', 'label' => 'Schedule assigned', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance.schedule_assignment_ended' => ['module' => 'attendance', 'label' => 'Schedule assignment ended', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],

    // leave
    'leave.submitted' => ['module' => 'leave', 'label' => 'Submitted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'leave.auto_approved' => ['module' => 'leave', 'label' => 'Auto approved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'leave.approved' => ['module' => 'leave', 'label' => 'Approved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'leave.rejected' => ['module' => 'leave', 'label' => 'Rejected', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'leave.cancelled' => ['module' => 'leave', 'label' => 'Cancelled', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'leave.returned' => ['module' => 'leave', 'label' => 'Returned', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'leave.document_downloaded' => ['module' => 'leave', 'label' => 'Leave document downloaded', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],

    // employee
    'employee.document_downloaded' => ['module' => 'employee', 'label' => 'Employee document downloaded', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'lifecycle.step_added' => ['module' => 'employee', 'label' => 'Step added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'lifecycle.step_completed' => ['module' => 'employee', 'label' => 'Step completed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'lifecycle.step_reopened' => ['module' => 'employee', 'label' => 'Step reopened', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'lifecycle.step_removed' => ['module' => 'employee', 'label' => 'Step removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'lifecycle.cancelled' => ['module' => 'employee', 'label' => 'Cancelled', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'lifecycle.completed' => ['module' => 'employee', 'label' => 'Completed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'lifecycle.started' => ['module' => 'employee', 'label' => 'Started', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'document.uploaded' => ['module' => 'employee', 'label' => 'Uploaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'document.removed' => ['module' => 'employee', 'label' => 'Removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'training.added' => ['module' => 'employee', 'label' => 'Added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'training.removed' => ['module' => 'employee', 'label' => 'Removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],

    // employee_profile
    'employee_profile.sensitive_viewed' => ['module' => 'employee_profile', 'label' => 'Protected HR fields viewed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'employee_profile.created' => ['module' => 'employee_profile', 'label' => 'Employee profile created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'employee_profile.updated' => ['module' => 'employee_profile', 'label' => 'Employee profile updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'employee_profile.deleted' => ['module' => 'employee_profile', 'label' => 'Employee profile deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'employee_profile.restored' => ['module' => 'employee_profile', 'label' => 'Employee profile restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],

    // performance_review
    'performance_review.viewed' => ['module' => 'performance_review', 'label' => 'Performance review viewed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.created' => ['module' => 'performance_review', 'label' => 'Performance review created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.updated' => ['module' => 'performance_review', 'label' => 'Performance review updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.deleted' => ['module' => 'performance_review', 'label' => 'Performance review deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],

    // project
    'project.created' => ['module' => 'project', 'label' => 'Created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.updated' => ['module' => 'project', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.participation_changed' => ['module' => 'project', 'label' => 'Participation changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.status_changed' => ['module' => 'project', 'label' => 'Status changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.archived' => ['module' => 'project', 'label' => 'Archived', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.restored' => ['module' => 'project', 'label' => 'Restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.member_added' => ['module' => 'project', 'label' => 'Member added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.member_removed' => ['module' => 'project', 'label' => 'Member removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.milestone_added' => ['module' => 'project', 'label' => 'Milestone added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.milestone_updated' => ['module' => 'project', 'label' => 'Milestone updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.milestone_removed' => ['module' => 'project', 'label' => 'Milestone removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.milestone_auto_completed' => ['module' => 'project', 'label' => 'Milestone auto completed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.deliverable_added' => ['module' => 'project', 'label' => 'Deliverable added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.deliverable_updated' => ['module' => 'project', 'label' => 'Deliverable updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.deliverable_removed' => ['module' => 'project', 'label' => 'Deliverable removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.dependency_added' => ['module' => 'project', 'label' => 'Dependency added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.dependency_removed' => ['module' => 'project', 'label' => 'Dependency removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.document_added' => ['module' => 'project', 'label' => 'Document added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.document_removed' => ['module' => 'project', 'label' => 'Document removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.risk_created' => ['module' => 'project', 'label' => 'Risk created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.risk_status_changed' => ['module' => 'project', 'label' => 'Risk status changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.risk_updated' => ['module' => 'project', 'label' => 'Risk updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.risk_archived' => ['module' => 'project', 'label' => 'Risk archived', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.scope_change_requested' => ['module' => 'project', 'label' => 'Scope change requested', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.scope_change_approved' => ['module' => 'project', 'label' => 'Scope change approved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.scope_change_rejected' => ['module' => 'project', 'label' => 'Scope change rejected', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.scope_change_withdrawn' => ['module' => 'project', 'label' => 'Scope change withdrawn', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.planned_end_date_changed_by_scope' => ['module' => 'project', 'label' => 'Planned end date changed by scope', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.document_downloaded' => ['module' => 'project', 'label' => 'Project document downloaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project.deleted' => ['module' => 'project', 'label' => 'Project deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // task
    'task.created' => ['module' => 'task', 'label' => 'Created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.updated' => ['module' => 'task', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.reviewer_assigned' => ['module' => 'task', 'label' => 'Reviewer assigned', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.estimated' => ['module' => 'task', 'label' => 'Sized (category, weight or effort)', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task_category.created' => ['module' => 'task', 'label' => 'Task category created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task_category.updated' => ['module' => 'task', 'label' => 'Task category updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task_category.deleted' => ['module' => 'task', 'label' => 'Task category deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.deadline_requested' => ['module' => 'task', 'label' => 'Deadline requested', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.deadline_approved' => ['module' => 'task', 'label' => 'Deadline approved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.deadline_rejected' => ['module' => 'task', 'label' => 'Deadline rejected', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.deadline_changed' => ['module' => 'task', 'label' => 'Deadline changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.commented' => ['module' => 'task', 'label' => 'Commented', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.status_changed' => ['module' => 'task', 'label' => 'Status changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.attachment_added' => ['module' => 'task', 'label' => 'Attachment added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.attachment_removed' => ['module' => 'task', 'label' => 'Attachment removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.checklist_added' => ['module' => 'task', 'label' => 'Checklist added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.checklist_toggled' => ['module' => 'task', 'label' => 'Checklist toggled', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.checklist_removed' => ['module' => 'task', 'label' => 'Checklist removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.dependency_added' => ['module' => 'task', 'label' => 'Dependency added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.dependency_removed' => ['module' => 'task', 'label' => 'Dependency removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.attachment_downloaded' => ['module' => 'task', 'label' => 'Task attachment downloaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.recurrence_spawned' => ['module' => 'task', 'label' => 'Task recurrence spawned', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'task.deleted' => ['module' => 'task', 'label' => 'Task deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // ticket
    'ticket.created' => ['module' => 'ticket', 'label' => 'Created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.updated' => ['module' => 'ticket', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.status_changed' => ['module' => 'ticket', 'label' => 'Status changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.commented' => ['module' => 'ticket', 'label' => 'Commented', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.first_responded' => ['module' => 'ticket', 'label' => 'First response recorded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.sla_warning' => ['module' => 'ticket', 'label' => 'SLA warning triggered', 'severity' => 'warning', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.sla_breached' => ['module' => 'ticket', 'label' => 'SLA breached', 'severity' => 'warning', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.escalated' => ['module' => 'ticket', 'label' => 'Escalated', 'severity' => 'warning', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.auto_closed' => ['module' => 'ticket', 'label' => 'Ticket auto-closed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.auto_reopened' => ['module' => 'ticket', 'label' => 'Ticket auto-reopened', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.assignees_changed' => ['module' => 'ticket', 'label' => 'Assignees changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.category_changed' => ['module' => 'ticket', 'label' => 'Category changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.attachment_added' => ['module' => 'ticket', 'label' => 'Attachment added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.attachment_removed' => ['module' => 'ticket', 'label' => 'Attachment removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.attachment_downloaded' => ['module' => 'ticket', 'label' => 'Ticket attachment downloaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket.deleted' => ['module' => 'ticket', 'label' => 'Ticket deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // timesheet
    'timesheet.created' => ['module' => 'timesheet', 'label' => 'Timesheet created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.updated' => ['module' => 'timesheet', 'label' => 'Timesheet updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.deleted' => ['module' => 'timesheet', 'label' => 'Timesheet deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.submitted' => ['module' => 'timesheet', 'label' => 'Timesheet submitted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.approved' => ['module' => 'timesheet', 'label' => 'Timesheet approved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.rejected' => ['module' => 'timesheet', 'label' => 'Timesheet rejected', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.time_logged' => ['module' => 'timesheet', 'label' => 'Time logged', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.time_deleted' => ['module' => 'timesheet', 'label' => 'Time deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'time_entry.created' => ['module' => 'time_entry', 'label' => 'Time entry created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'time_entry.updated' => ['module' => 'time_entry', 'label' => 'Time entry updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'time_entry.deleted' => ['module' => 'time_entry', 'label' => 'Time entry deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // meeting
    'meeting.created' => ['module' => 'meeting', 'label' => 'Created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.updated' => ['module' => 'meeting', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.notes_updated' => ['module' => 'meeting', 'label' => 'Notes updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.status_changed' => ['module' => 'meeting', 'label' => 'Status changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.action_item_added' => ['module' => 'meeting', 'label' => 'Action item added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.action_item_updated' => ['module' => 'meeting', 'label' => 'Action item updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.action_item_removed' => ['module' => 'meeting', 'label' => 'Action item removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.action_item_promoted' => ['module' => 'meeting', 'label' => 'Action item promoted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.attachment_added' => ['module' => 'meeting', 'label' => 'Attachment added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.attachment_removed' => ['module' => 'meeting', 'label' => 'Attachment removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.attachment_downloaded' => ['module' => 'meeting', 'label' => 'Meeting attachment downloaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.note_added' => ['module' => 'meeting', 'label' => 'Note added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.note_updated' => ['module' => 'meeting', 'label' => 'Note updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.note_removed' => ['module' => 'meeting', 'label' => 'Note removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting.deleted' => ['module' => 'meeting', 'label' => 'Meeting deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // weekly_plan
    'weekly_plan.created' => ['module' => 'weekly_plan', 'label' => 'Created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.updated' => ['module' => 'weekly_plan', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.commitment_amended' => ['module' => 'weekly_plan', 'label' => 'Commitment amended', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.commitment_removed' => ['module' => 'weekly_plan', 'label' => 'Commitment removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.closed' => ['module' => 'weekly_plan', 'label' => 'Closed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.commitment_check_in' => ['module' => 'weekly_plan', 'label' => 'Commitment check in', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.commitment_actual_updated' => ['module' => 'weekly_plan', 'label' => 'Commitment actual updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.evidence_added' => ['module' => 'weekly_plan', 'label' => 'Evidence added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.evidence_removed' => ['module' => 'weekly_plan', 'label' => 'Evidence removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.status_changed' => ['module' => 'weekly_plan', 'label' => 'Status changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.commitment_status' => ['module' => 'weekly_plan', 'label' => 'Commitment status', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.commitment_dependency_added' => ['module' => 'weekly_plan', 'label' => 'Commitment dependency added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.commitment_dependency_removed' => ['module' => 'weekly_plan', 'label' => 'Commitment dependency removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.report_created' => ['module' => 'weekly_plan', 'label' => 'Report created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.report_submitted' => ['module' => 'weekly_plan', 'label' => 'Report submitted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.report_approved' => ['module' => 'weekly_plan', 'label' => 'Report approved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.report_returned' => ['module' => 'weekly_plan', 'label' => 'Report returned', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.evidence_downloaded' => ['module' => 'weekly_plan', 'label' => 'Weekly plan evidence downloaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_plan.deleted' => ['module' => 'weekly_plan', 'label' => 'Weekly plan deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // monthly_plan
    'monthly_plan.created' => ['module' => 'monthly_plan', 'label' => 'Created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.updated' => ['module' => 'monthly_plan', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.commitment_amended' => ['module' => 'monthly_plan', 'label' => 'Commitment amended', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.commitment_removed' => ['module' => 'monthly_plan', 'label' => 'Commitment removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.closed' => ['module' => 'monthly_plan', 'label' => 'Closed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.commitment_check_in' => ['module' => 'monthly_plan', 'label' => 'Commitment check in', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.commitment_actual_updated' => ['module' => 'monthly_plan', 'label' => 'Commitment actual updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.evidence_added' => ['module' => 'monthly_plan', 'label' => 'Evidence added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.evidence_removed' => ['module' => 'monthly_plan', 'label' => 'Evidence removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.status_changed' => ['module' => 'monthly_plan', 'label' => 'Status changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.commitment_status' => ['module' => 'monthly_plan', 'label' => 'Commitment status', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.commitment_dependency_added' => ['module' => 'monthly_plan', 'label' => 'Commitment dependency added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.commitment_dependency_removed' => ['module' => 'monthly_plan', 'label' => 'Commitment dependency removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.report_created' => ['module' => 'monthly_plan', 'label' => 'Report created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.report_submitted' => ['module' => 'monthly_plan', 'label' => 'Report submitted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.report_approved' => ['module' => 'monthly_plan', 'label' => 'Report approved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.report_returned' => ['module' => 'monthly_plan', 'label' => 'Report returned', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.evidence_downloaded' => ['module' => 'monthly_plan', 'label' => 'Monthly plan evidence downloaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'monthly_plan.deleted' => ['module' => 'monthly_plan', 'label' => 'Monthly plan deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // workflow
    'workflow.created' => ['module' => 'workflow', 'label' => 'Workflow created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.updated' => ['module' => 'workflow', 'label' => 'Workflow updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.deleted' => ['module' => 'workflow', 'label' => 'Workflow deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.definition_updated' => ['module' => 'workflow', 'label' => 'Definition updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.transition_added' => ['module' => 'workflow', 'label' => 'Transition added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.transition_changed' => ['module' => 'workflow', 'label' => 'Transition changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.transition_removed' => ['module' => 'workflow', 'label' => 'Transition removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.status_created' => ['module' => 'workflow', 'label' => 'Status created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.status_updated' => ['module' => 'workflow', 'label' => 'Status updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.status_renamed' => ['module' => 'workflow', 'label' => 'Status renamed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.status_toggled' => ['module' => 'workflow', 'label' => 'Status toggled', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'workflow.statuses_reordered' => ['module' => 'workflow', 'label' => 'Statuses reordered', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // lookups
    'lookup.created' => ['module' => 'system_settings', 'label' => 'Lookup created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lookup.updated' => ['module' => 'system_settings', 'label' => 'Lookup updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lookup.reordered' => ['module' => 'system_settings', 'label' => 'Lookups reordered', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lookup.toggled' => ['module' => 'system_settings', 'label' => 'Lookup toggled', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lookup.deleted' => ['module' => 'system_settings', 'label' => 'Lookup deleted', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'operational'],

    // system_settings
    'system_settings.updated' => ['module' => 'system_settings', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'system_settings.reset' => ['module' => 'system_settings', 'label' => 'Reset', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'executive_digest.settings_updated' => ['module' => 'executive_digest', 'label' => 'Settings updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],

    // customer
    'customer.created' => ['module' => 'customer', 'label' => 'Created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'customer.updated' => ['module' => 'customer', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'customer.archived' => ['module' => 'customer', 'label' => 'Archived', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'customer.deleted' => ['module' => 'customer', 'label' => 'Customer deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'customer.restored' => ['module' => 'customer', 'label' => 'Customer restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // activity
    'activity.created' => ['module' => 'activity', 'label' => 'Created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'activity.updated' => ['module' => 'activity', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'activity.deleted' => ['module' => 'activity', 'label' => 'Activity deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'activity.restored' => ['module' => 'activity', 'label' => 'Activity restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // lead
    'lead.assigned' => ['module' => 'lead', 'label' => 'Lead assigned', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.campaign_conversion_attributed' => ['module' => 'lead', 'label' => 'Campaign conversion attributed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.campaign_touch' => ['module' => 'lead', 'label' => 'Campaign touch recorded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.converted' => ['module' => 'lead', 'label' => 'Converted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.created' => ['module' => 'lead', 'label' => 'Lead created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.deleted' => ['module' => 'lead', 'label' => 'Lead deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.merged' => ['module' => 'lead', 'label' => 'Lead merged', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.reassigned' => ['module' => 'lead', 'label' => 'Lead reassigned', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.restored' => ['module' => 'lead', 'label' => 'Lead restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.sales_handoff' => ['module' => 'lead', 'label' => 'Sales handoff reviewed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.sales_handoff_reviewed' => ['module' => 'lead', 'label' => 'Sales handoff reviewed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'lead.updated' => ['module' => 'lead', 'label' => 'Lead updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // campaign
    'campaign.created' => ['module' => 'campaign', 'label' => 'Campaign created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'campaign.updated' => ['module' => 'campaign', 'label' => 'Campaign updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'campaign.deleted' => ['module' => 'campaign', 'label' => 'Campaign deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'campaign.restored' => ['module' => 'campaign', 'label' => 'Campaign restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'campaign.lead_attached' => ['module' => 'campaign', 'label' => 'Lead attached to campaign', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // crm_segment
    'crm_segment.created' => ['module' => 'crm_segment', 'label' => 'Audience segment created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_segment.updated' => ['module' => 'crm_segment', 'label' => 'Audience segment updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_segment.deleted' => ['module' => 'crm_segment', 'label' => 'Audience segment deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_segment.restored' => ['module' => 'crm_segment', 'label' => 'Audience segment restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // opportunity
    'opportunity.stage_changed' => ['module' => 'opportunity', 'label' => 'Stage changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // pipeline_stage
    'pipeline_stage.created' => ['module' => 'pipeline_stage', 'label' => 'Pipeline stage created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'pipeline_stage.updated' => ['module' => 'pipeline_stage', 'label' => 'Pipeline stage updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'pipeline_stage.transitions_updated' => ['module' => 'pipeline_stage', 'label' => 'Pipeline stage transitions updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'opportunity.created' => ['module' => 'opportunity', 'label' => 'Opportunity created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'opportunity.updated' => ['module' => 'opportunity', 'label' => 'Opportunity updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'opportunity.deleted' => ['module' => 'opportunity', 'label' => 'Opportunity deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'opportunity.restored' => ['module' => 'opportunity', 'label' => 'Opportunity restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // crm
    'crm.customer_document_downloaded' => ['module' => 'crm', 'label' => 'Customer document downloaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm.customer_document_uploaded' => ['module' => 'crm', 'label' => 'Customer document uploaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // report
    'report.exported' => ['module' => 'report', 'label' => 'Report exported', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'report.viewed' => ['module' => 'report', 'label' => 'Confidential report viewed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],

    // security
    'security.access_denied' => ['module' => 'security', 'label' => 'Access denied', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'security'],

    // platform
    'platform.job_failed' => ['module' => 'platform', 'label' => 'Background job failed', 'severity' => 'warning', 'sensitive' => false, 'retention' => 'operational'],
    'platform.scheduler_failed' => ['module' => 'platform', 'label' => 'Scheduled task failed', 'severity' => 'warning', 'sensitive' => false, 'retention' => 'operational'],

    // audit
    'audit.viewed' => ['module' => 'audit', 'label' => 'Audit log viewed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'audit.exported' => ['module' => 'audit', 'label' => 'Audit log exported', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'audit.verified' => ['module' => 'audit', 'label' => 'Audit integrity verified', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'audit.sealed' => ['module' => 'audit', 'label' => 'Audit day sealed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'audit.verification_failed' => ['module' => 'audit', 'label' => 'Audit integrity check FAILED', 'severity' => 'critical', 'sensitive' => true, 'retention' => 'security'],
    'audit.alert_raised' => ['module' => 'audit', 'label' => 'Audit alert raised', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'security'],

    // knowledge_document
    'knowledge_document.uploaded' => ['module' => 'knowledge_document', 'label' => 'Uploaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'knowledge_document.viewed' => ['module' => 'knowledge_document', 'label' => 'Viewed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'knowledge_document.downloaded' => ['module' => 'knowledge_document', 'label' => 'Downloaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'knowledge_document.version_added' => ['module' => 'knowledge_document', 'label' => 'Version added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'knowledge_document.approved' => ['module' => 'knowledge_document', 'label' => 'Approved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'knowledge_document.expired' => ['module' => 'knowledge_document', 'label' => 'Expired', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'knowledge_document.number_issued' => ['module' => 'knowledge_document', 'label' => 'Number issued', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // chat
    'chat.channel_created' => ['module' => 'chat', 'label' => 'Channel created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'chat.channel_archived' => ['module' => 'chat', 'label' => 'Channel archived', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'chat.group_created' => ['module' => 'chat', 'label' => 'Group created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'chat.group_archived' => ['module' => 'chat', 'label' => 'Group archived', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'chat.conversation_restored' => ['module' => 'chat', 'label' => 'Conversation restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'chat.member_added' => ['module' => 'chat', 'label' => 'Member added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'chat.member_removed' => ['module' => 'chat', 'label' => 'Member removed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'chat.message_edited' => ['module' => 'chat', 'label' => 'Message edited', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'chat.message_deleted' => ['module' => 'chat', 'label' => 'Message deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'chat.message_flagged' => ['module' => 'chat', 'label' => 'Message flagged', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // dashboard
    'dashboard.widget_configured' => ['module' => 'dashboard', 'label' => 'Widget configured', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // permission
    'permission.created' => ['module' => 'permission', 'label' => 'Permission created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'permission.updated' => ['module' => 'permission', 'label' => 'Permission updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'security'],
    'permission.deleted' => ['module' => 'permission', 'label' => 'Permission deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'security'],

    // organizational_unit
    'organizational_unit.created' => ['module' => 'organizational_unit', 'label' => 'Organizational unit created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organizational_unit.updated' => ['module' => 'organizational_unit', 'label' => 'Organizational unit updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organizational_unit.deleted' => ['module' => 'organizational_unit', 'label' => 'Organizational unit deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organizational_unit.restored' => ['module' => 'organizational_unit', 'label' => 'Organizational unit restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // organizational_membership
    'organizational_membership.created' => ['module' => 'organizational_membership', 'label' => 'Organizational membership created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organizational_membership.updated' => ['module' => 'organizational_membership', 'label' => 'Organizational membership updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organizational_membership.deleted' => ['module' => 'organizational_membership', 'label' => 'Organizational membership deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // employee_lifecycle_case
    'employee_lifecycle_case.created' => ['module' => 'employee_lifecycle_case', 'label' => 'Employee lifecycle case created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'employee_lifecycle_case.updated' => ['module' => 'employee_lifecycle_case', 'label' => 'Employee lifecycle case updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'employee_lifecycle_case.deleted' => ['module' => 'employee_lifecycle_case', 'label' => 'Employee lifecycle case deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],

    // leave_request
    'leave_request.created' => ['module' => 'leave_request', 'label' => 'Leave request created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'leave_request.updated' => ['module' => 'leave_request', 'label' => 'Leave request updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'leave_request.deleted' => ['module' => 'leave_request', 'label' => 'Leave request deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],

    // leave_type
    'leave_type.created' => ['module' => 'leave_type', 'label' => 'Leave type created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'leave_type.updated' => ['module' => 'leave_type', 'label' => 'Leave type updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'leave_type.deleted' => ['module' => 'leave_type', 'label' => 'Leave type deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],

    // attendance_record
    'attendance_record.created' => ['module' => 'attendance_record', 'label' => 'Attendance record created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance_record.updated' => ['module' => 'attendance_record', 'label' => 'Attendance record updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance_record.deleted' => ['module' => 'attendance_record', 'label' => 'Attendance record deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],

    // attendance_correction_request
    'attendance_correction_request.created' => ['module' => 'attendance_correction_request', 'label' => 'Attendance correction request created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance_correction_request.updated' => ['module' => 'attendance_correction_request', 'label' => 'Attendance correction request updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],
    'attendance_correction_request.deleted' => ['module' => 'attendance_correction_request', 'label' => 'Attendance correction request deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'hr'],

    // work_schedule
    'work_schedule.created' => ['module' => 'work_schedule', 'label' => 'Work schedule created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'work_schedule.updated' => ['module' => 'work_schedule', 'label' => 'Work schedule updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'work_schedule.deleted' => ['module' => 'work_schedule', 'label' => 'Work schedule deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // project_milestone
    'project_milestone.created' => ['module' => 'project_milestone', 'label' => 'Project milestone created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_milestone.updated' => ['module' => 'project_milestone', 'label' => 'Project milestone updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_milestone.deleted' => ['module' => 'project_milestone', 'label' => 'Project milestone deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // project_risk
    'project_risk.created' => ['module' => 'project_risk', 'label' => 'Project risk created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_risk.updated' => ['module' => 'project_risk', 'label' => 'Project risk updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_risk.deleted' => ['module' => 'project_risk', 'label' => 'Project risk deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_risk.restored' => ['module' => 'project_risk', 'label' => 'Project risk restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // ticket_type
    'ticket_type.created' => ['module' => 'ticket_type', 'label' => 'Ticket type created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_type.updated' => ['module' => 'ticket_type', 'label' => 'Ticket type updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_type.deleted' => ['module' => 'ticket_type', 'label' => 'Ticket type deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // ticket_attachment
    'ticket_attachment.created' => ['module' => 'ticket_attachment', 'label' => 'Ticket attachment created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_attachment.updated' => ['module' => 'ticket_attachment', 'label' => 'Ticket attachment updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_attachment.deleted' => ['module' => 'ticket_attachment', 'label' => 'Ticket attachment deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // ticket_category
    'ticket_category.created' => ['module' => 'ticket_category', 'label' => 'Ticket category created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_category.updated' => ['module' => 'ticket_category', 'label' => 'Ticket category updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_category.deleted' => ['module' => 'ticket_category', 'label' => 'Ticket category deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // ticket_escalation_rule
    'ticket_escalation_rule.created' => ['module' => 'ticket_escalation_rule', 'label' => 'Ticket escalation rule created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_escalation_rule.updated' => ['module' => 'ticket_escalation_rule', 'label' => 'Ticket escalation rule updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_escalation_rule.deleted' => ['module' => 'ticket_escalation_rule', 'label' => 'Ticket escalation rule deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // ticket_field_definition
    'ticket_field_definition.created' => ['module' => 'ticket_field_definition', 'label' => 'Ticket field definition created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_field_definition.updated' => ['module' => 'ticket_field_definition', 'label' => 'Ticket field definition updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_field_definition.deleted' => ['module' => 'ticket_field_definition', 'label' => 'Ticket field definition deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // ticket_sla_policy
    'ticket_sla_policy.created' => ['module' => 'ticket_sla_policy', 'label' => 'Ticket SLA policy created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_sla_policy.updated' => ['module' => 'ticket_sla_policy', 'label' => 'Ticket SLA policy updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'ticket_sla_policy.deleted' => ['module' => 'ticket_sla_policy', 'label' => 'Ticket SLA policy deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // weekly_commitment
    'weekly_commitment.created' => ['module' => 'weekly_commitment', 'label' => 'Weekly commitment created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_commitment.updated' => ['module' => 'weekly_commitment', 'label' => 'Weekly commitment updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'weekly_commitment.deleted' => ['module' => 'weekly_commitment', 'label' => 'Weekly commitment deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // timesheet
    'timesheet.created' => ['module' => 'timesheet', 'label' => 'Timesheet created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.updated' => ['module' => 'timesheet', 'label' => 'Timesheet updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.deleted' => ['module' => 'timesheet', 'label' => 'Timesheet deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.submitted' => ['module' => 'timesheet', 'label' => 'Timesheet submitted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.approved' => ['module' => 'timesheet', 'label' => 'Timesheet approved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.rejected' => ['module' => 'timesheet', 'label' => 'Timesheet rejected', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.time_logged' => ['module' => 'timesheet', 'label' => 'Time logged', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'timesheet.time_deleted' => ['module' => 'timesheet', 'label' => 'Time deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'time_entry.created' => ['module' => 'time_entry', 'label' => 'Time entry created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'time_entry.updated' => ['module' => 'time_entry', 'label' => 'Time entry updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'time_entry.deleted' => ['module' => 'time_entry', 'label' => 'Time entry deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // meeting_action_item
    'meeting_action_item.created' => ['module' => 'meeting_action_item', 'label' => 'Meeting action item created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting_action_item.updated' => ['module' => 'meeting_action_item', 'label' => 'Meeting action item updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'meeting_action_item.deleted' => ['module' => 'meeting_action_item', 'label' => 'Meeting action item deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // contact
    'contact.created' => ['module' => 'contact', 'label' => 'Contact created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'contact.deleted' => ['module' => 'contact', 'label' => 'Contact deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'contact.merged' => ['module' => 'contact', 'label' => 'Contact merged', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'contact.restored' => ['module' => 'contact', 'label' => 'Contact restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'contact.updated' => ['module' => 'contact', 'label' => 'Contact updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // organization
    'organization.created' => ['module' => 'organization', 'label' => 'Organization created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organization.deleted' => ['module' => 'organization', 'label' => 'Organization deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organization.merged' => ['module' => 'organization', 'label' => 'Organization merged', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organization.restored' => ['module' => 'organization', 'label' => 'Organization restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organization.updated' => ['module' => 'organization', 'label' => 'Organization updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // crm_ticket
    'crm_ticket.created' => ['module' => 'crm_ticket', 'label' => 'Crm ticket created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_ticket.updated' => ['module' => 'crm_ticket', 'label' => 'Crm ticket updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_ticket.deleted' => ['module' => 'crm_ticket', 'label' => 'Crm ticket deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_ticket.restored' => ['module' => 'crm_ticket', 'label' => 'Crm ticket restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // custom_field_definition
    'custom_field_definition.created' => ['module' => 'custom_field_definition', 'label' => 'Custom field definition created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'custom_field_definition.updated' => ['module' => 'custom_field_definition', 'label' => 'Custom field definition updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'custom_field_definition.deleted' => ['module' => 'custom_field_definition', 'label' => 'Custom field definition deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // system_setting
    'system_setting.created' => ['module' => 'system_setting', 'label' => 'System setting created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'system_setting.updated' => ['module' => 'system_setting', 'label' => 'System setting updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'system_setting.deleted' => ['module' => 'system_setting', 'label' => 'System setting deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // performance_goal
    'performance_goal.created' => ['module' => 'performance_goal', 'label' => 'Performance goal created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_goal.updated' => ['module' => 'performance_goal', 'label' => 'Performance goal updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_goal.deleted' => ['module' => 'performance_goal', 'label' => 'Performance goal deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],

    // notification_event_setting
    'notification_event_setting.created' => ['module' => 'notification_event_setting', 'label' => 'Notification event setting created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'notification_event_setting.updated' => ['module' => 'notification_event_setting', 'label' => 'Notification event setting updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'notification_event_setting.deleted' => ['module' => 'notification_event_setting', 'label' => 'Notification event setting deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // notification_escalation_rule
    'notification_escalation_rule.created' => ['module' => 'notification_escalation_rule', 'label' => 'Notification escalation rule created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'notification_escalation_rule.updated' => ['module' => 'notification_escalation_rule', 'label' => 'Notification escalation rule updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'notification_escalation_rule.deleted' => ['module' => 'notification_escalation_rule', 'label' => 'Notification escalation rule deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // status_transition
    'status_transition.created' => ['module' => 'status_transition', 'label' => 'Status transition created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'status_transition.updated' => ['module' => 'status_transition', 'label' => 'Status transition updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'status_transition.deleted' => ['module' => 'status_transition', 'label' => 'Status transition deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // organizational_unit_type
    'organizational_unit_type.created' => ['module' => 'organizational_unit_type', 'label' => 'Organizational unit type created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organizational_unit_type.updated' => ['module' => 'organizational_unit_type', 'label' => 'Organizational unit type updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'organizational_unit_type.deleted' => ['module' => 'organizational_unit_type', 'label' => 'Organizational unit type deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // job_title
    'job_title.created' => ['module' => 'job_title', 'label' => 'Job title created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'job_title.updated' => ['module' => 'job_title', 'label' => 'Job title updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'job_title.deleted' => ['module' => 'job_title', 'label' => 'Job title deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'job_title.restored' => ['module' => 'job_title', 'label' => 'Job title restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // finance_setup
    'finance_setup.initialized' => ['module' => 'finance_settings', 'label' => 'Finance setup initialized', 'severity' => 'notice', 'sensitive' => true, 'retention' => 'operational'],

    // finance_account
    'finance_account.created' => ['module' => 'finance_account', 'label' => 'Finance account created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_account.updated' => ['module' => 'finance_account', 'label' => 'Finance account updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_account.deleted' => ['module' => 'finance_account', 'label' => 'Finance account deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_account.restored' => ['module' => 'finance_account', 'label' => 'Finance account restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_tax_rate
    'finance_tax_rate.created' => ['module' => 'finance_tax_rate', 'label' => 'Tax rate created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_tax_rate.updated' => ['module' => 'finance_tax_rate', 'label' => 'Tax rate updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_tax_rate.deleted' => ['module' => 'finance_tax_rate', 'label' => 'Tax rate deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_tax_rate.restored' => ['module' => 'finance_tax_rate', 'label' => 'Tax rate restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_fiscal_year
    'finance_fiscal_year.created' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal year created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_year.updated' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal year updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_year.deleted' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal year deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_year.closed' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal year closed', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_year.reopened' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal year reopened', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_year.budgets_updated' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal year budgets updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_year.budgets_copied' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal year budgets copied', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_fiscal_period
    'finance_fiscal_period.created' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal period created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_period.updated' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal period updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_period.deleted' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal period deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_period.closed' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal period closed', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_period.reopened' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal period reopened', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_period.budgets_updated' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal period budgets updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_fiscal_period.budgets_copied' => ['module' => 'finance_fiscal_period', 'label' => 'Fiscal period budgets copied', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_cost_center
    'finance_cost_center.created' => ['module' => 'finance_cost_center', 'label' => 'Cost center created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_cost_center.updated' => ['module' => 'finance_cost_center', 'label' => 'Cost center updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_cost_center.deleted' => ['module' => 'finance_cost_center', 'label' => 'Cost center deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_cost_center.restored' => ['module' => 'finance_cost_center', 'label' => 'Cost center restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_budget_batch
    'finance_budget_batch.created' => ['module' => 'finance_fiscal_period', 'label' => 'Budget batch created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],
    'finance_budget_batch.updated' => ['module' => 'finance_fiscal_period', 'label' => 'Budget batch updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],
    'finance_budget_batch.posted' => ['module' => 'finance_fiscal_period', 'label' => 'Budget batch posted and locked', 'severity' => 'notice', 'sensitive' => true, 'retention' => 'financial'],
    'finance_budget_batch.deleted' => ['module' => 'finance_fiscal_period', 'label' => 'Draft budget batch deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'financial'],

    // finance_expense_category
    'finance_expense_category.created' => ['module' => 'finance_expense_category', 'label' => 'Expense category created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_expense_category.updated' => ['module' => 'finance_expense_category', 'label' => 'Expense category updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_expense_category.deleted' => ['module' => 'finance_expense_category', 'label' => 'Expense category deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_expense_category.restored' => ['module' => 'finance_expense_category', 'label' => 'Expense category restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_tax_type
    'finance_tax_type.created' => ['module' => 'finance_tax_type', 'label' => 'Tax type created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_tax_type.updated' => ['module' => 'finance_tax_type', 'label' => 'Tax type updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_tax_type.deleted' => ['module' => 'finance_tax_type', 'label' => 'Tax type deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_tax_type.restored' => ['module' => 'finance_tax_type', 'label' => 'Tax type restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_invoice
    'finance_invoice.created' => ['module' => 'finance_invoice', 'label' => 'Invoice created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_invoice.updated' => ['module' => 'finance_invoice', 'label' => 'Invoice updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_invoice.deleted' => ['module' => 'finance_invoice', 'label' => 'Invoice deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_invoice.restored' => ['module' => 'finance_invoice', 'label' => 'Invoice restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_invoice.sent' => ['module' => 'finance_invoice', 'label' => 'Invoice issued/sent', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_invoice.voided' => ['module' => 'finance_invoice', 'label' => 'Invoice voided', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_invoice.billed_from_timesheets' => ['module' => 'finance_invoice', 'label' => 'Invoice generated from timesheets', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_project_billing_rate
    'finance_project_billing_rate.created' => ['module' => 'finance_project_billing_rate', 'label' => 'Project billing rate created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_project_billing_rate.updated' => ['module' => 'finance_project_billing_rate', 'label' => 'Project billing rate updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_project_billing_rate.deleted' => ['module' => 'finance_project_billing_rate', 'label' => 'Project billing rate deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],

    // finance_payment
    'finance_payment.created' => ['module' => 'finance_payment', 'label' => 'Payment created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_payment.updated' => ['module' => 'finance_payment', 'label' => 'Payment updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_payment.deleted' => ['module' => 'finance_payment', 'label' => 'Payment deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_payment.recorded' => ['module' => 'finance_payment', 'label' => 'Customer payment recorded', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_journal_entry
    'finance_journal_entry.created' => ['module' => 'finance_journal_entry', 'label' => 'Journal entry created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_journal_entry.posted' => ['module' => 'finance_journal_entry', 'label' => 'Journal entry posted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_journal_entry.reversed' => ['module' => 'finance_journal_entry', 'label' => 'Journal entry reversed', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_journal_entry.updated' => ['module' => 'finance_journal_entry', 'label' => 'Journal entry updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_journal_entry.deleted' => ['module' => 'finance_journal_entry', 'label' => 'Journal entry deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],

    // finance_credit_note
    'finance_credit_note.created' => ['module' => 'finance_credit_note', 'label' => 'Credit note created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_credit_note.updated' => ['module' => 'finance_credit_note', 'label' => 'Credit note updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_credit_note.deleted' => ['module' => 'finance_credit_note', 'label' => 'Credit note deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_credit_note.restored' => ['module' => 'finance_credit_note', 'label' => 'Credit note restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_credit_note.issued' => ['module' => 'finance_credit_note', 'label' => 'Credit note issued & posted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],

    // finance_vendor
    'finance_vendor.created' => ['module' => 'finance_vendor', 'label' => 'Vendor created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_vendor.updated' => ['module' => 'finance_vendor', 'label' => 'Vendor updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_vendor.deleted' => ['module' => 'finance_vendor', 'label' => 'Vendor deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_vendor.restored' => ['module' => 'finance_vendor', 'label' => 'Vendor restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_bill
    'finance_bill.created' => ['module' => 'finance_bill', 'label' => 'Vendor bill created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bill.updated' => ['module' => 'finance_bill', 'label' => 'Vendor bill updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bill.deleted' => ['module' => 'finance_bill', 'label' => 'Vendor bill deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bill.restored' => ['module' => 'finance_bill', 'label' => 'Vendor bill restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bill.posted' => ['module' => 'finance_bill', 'label' => 'Vendor bill posted to AP', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bill.voided' => ['module' => 'finance_bill', 'label' => 'Vendor bill voided', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],

    // finance_bill_payment
    'finance_bill_payment.created' => ['module' => 'finance_bill_payment', 'label' => 'Bill payment created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bill_payment.updated' => ['module' => 'finance_bill_payment', 'label' => 'Bill payment updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bill_payment.deleted' => ['module' => 'finance_bill_payment', 'label' => 'Bill payment deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bill_payment.recorded' => ['module' => 'finance_bill_payment', 'label' => 'Vendor bill payment recorded', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_bank_account
    'finance_bank_account.created' => ['module' => 'finance_bank_account', 'label' => 'Bank account created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bank_account.updated' => ['module' => 'finance_bank_account', 'label' => 'Bank account updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bank_account.deleted' => ['module' => 'finance_bank_account', 'label' => 'Bank account deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bank_account.restored' => ['module' => 'finance_bank_account', 'label' => 'Bank account restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_bank_reconciliation
    'finance_bank_reconciliation.created' => ['module' => 'finance_bank_reconciliation', 'label' => 'Bank reconciliation created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bank_reconciliation.updated' => ['module' => 'finance_bank_reconciliation', 'label' => 'Bank reconciliation updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bank_reconciliation.deleted' => ['module' => 'finance_bank_reconciliation', 'label' => 'Bank reconciliation deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bank_reconciliation.started' => ['module' => 'finance_bank_reconciliation', 'label' => 'Bank reconciliation started', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_bank_reconciliation.completed' => ['module' => 'finance_bank_reconciliation', 'label' => 'Bank reconciliation completed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // finance_expense
    'finance_expense.created' => ['module' => 'finance_expense', 'label' => 'Expense claim created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_expense.updated' => ['module' => 'finance_expense', 'label' => 'Expense claim updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_expense.deleted' => ['module' => 'finance_expense', 'label' => 'Expense claim deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_expense.restored' => ['module' => 'finance_expense', 'label' => 'Expense claim restored', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_expense.submitted' => ['module' => 'finance_expense', 'label' => 'Expense claim submitted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_expense.approved' => ['module' => 'finance_expense', 'label' => 'Expense claim approved', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'finance_expense.rejected' => ['module' => 'finance_expense', 'label' => 'Expense claim rejected', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'operational'],
    'finance_expense.paid' => ['module' => 'finance_expense', 'label' => 'Expense claim reimbursed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],

    // employee_lifecycle_template
    'employee_lifecycle_template.created' => ['module' => 'employee_lifecycle_template', 'label' => 'Employee lifecycle template created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'employee_lifecycle_template.updated' => ['module' => 'employee_lifecycle_template', 'label' => 'Employee lifecycle template updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'employee_lifecycle_template.deleted' => ['module' => 'employee_lifecycle_template', 'label' => 'Employee lifecycle template deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // holiday
    'holiday.created' => ['module' => 'holiday', 'label' => 'Holiday created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'holiday.updated' => ['module' => 'holiday', 'label' => 'Holiday updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'holiday.deleted' => ['module' => 'holiday', 'label' => 'Holiday deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // performance (SRS 15)
    'performance_cycle.created' => ['module' => 'performance_cycle', 'label' => 'Performance cycle created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_cycle.updated' => ['module' => 'performance_cycle', 'label' => 'Performance cycle updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_cycle.deleted' => ['module' => 'performance_cycle', 'label' => 'Performance cycle deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_criterion.created' => ['module' => 'performance_criterion', 'label' => 'Performance criterion created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_criterion.updated' => ['module' => 'performance_criterion', 'label' => 'Performance criterion updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_criterion.deleted' => ['module' => 'performance_criterion', 'label' => 'Performance criterion deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_rating.created' => ['module' => 'performance_rating', 'label' => 'Performance rating created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_rating.updated' => ['module' => 'performance_rating', 'label' => 'Performance rating updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_rating.deleted' => ['module' => 'performance_rating', 'label' => 'Performance rating deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_evidence.created' => ['module' => 'performance_evidence', 'label' => 'Performance evidence created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_evidence.updated' => ['module' => 'performance_evidence', 'label' => 'Performance evidence updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_evidence.deleted' => ['module' => 'performance_evidence', 'label' => 'Performance evidence deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_feedback.created' => ['module' => 'performance_feedback', 'label' => 'Performance feedback created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_feedback.updated' => ['module' => 'performance_feedback', 'label' => 'Performance feedback updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_feedback.deleted' => ['module' => 'performance_feedback', 'label' => 'Performance feedback deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_feedback_request.created' => ['module' => 'performance_feedback_request', 'label' => 'Performance feedback request created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_feedback_request.updated' => ['module' => 'performance_feedback_request', 'label' => 'Performance feedback request updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_feedback_request.deleted' => ['module' => 'performance_feedback_request', 'label' => 'Performance feedback request deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_development_plan.created' => ['module' => 'performance_development_plan', 'label' => 'Performance development plan created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_development_plan.updated' => ['module' => 'performance_development_plan', 'label' => 'Performance development plan updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_development_plan.deleted' => ['module' => 'performance_development_plan', 'label' => 'Performance development plan deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_development_item.created' => ['module' => 'performance_development_item', 'label' => 'Performance development item created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_development_item.updated' => ['module' => 'performance_development_item', 'label' => 'Performance development item updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_development_item.deleted' => ['module' => 'performance_development_item', 'label' => 'Performance development item deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_training_recommendation.created' => ['module' => 'performance_training_recommendation', 'label' => 'Performance training recommendation created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_training_recommendation.updated' => ['module' => 'performance_training_recommendation', 'label' => 'Performance training recommendation updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_training_recommendation.deleted' => ['module' => 'performance_training_recommendation', 'label' => 'Performance training recommendation deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.started' => ['module' => 'performance_review', 'label' => 'Performance review started', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.self_submitted' => ['module' => 'performance_review', 'label' => 'Performance review self submitted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.manager_submitted' => ['module' => 'performance_review', 'label' => 'Performance review manager submitted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.approved' => ['module' => 'performance_review', 'label' => 'Performance review approved', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.returned' => ['module' => 'performance_review', 'label' => 'Performance review returned', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.released' => ['module' => 'performance_review', 'label' => 'Performance review released', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.cancelled' => ['module' => 'performance_review', 'label' => 'Performance review cancelled', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.amended' => ['module' => 'performance_review', 'label' => 'Performance review amended', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.acknowledged' => ['module' => 'performance_review', 'label' => 'Performance review acknowledged', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_review.reassigned' => ['module' => 'performance_review', 'label' => 'Performance review reassigned', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_goal.agreed' => ['module' => 'performance_goal', 'label' => 'Performance goal agreed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_goal.progress_updated' => ['module' => 'performance_goal', 'label' => 'Performance goal progress updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_goal.finished' => ['module' => 'performance_goal', 'label' => 'Performance goal finished', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_cycle.opened' => ['module' => 'performance_cycle', 'label' => 'Performance cycle opened', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_cycle.closed' => ['module' => 'performance_cycle', 'label' => 'Performance cycle closed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_development_plan.agreed' => ['module' => 'performance_development_plan', 'label' => 'Performance development plan agreed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],
    'performance_feedback.viewed' => ['module' => 'performance_feedback', 'label' => 'Performance feedback viewed', 'severity' => 'info', 'sensitive' => true, 'retention' => 'hr'],

    // business documents (controlled document register)
    'business_document.created' => ['module' => 'document', 'label' => 'Created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'business_document.updated' => ['module' => 'document', 'label' => 'Updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'business_document.deleted' => ['module' => 'document', 'label' => 'Deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'business_document.restored' => ['module' => 'document', 'label' => 'Restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'business_document.version_added' => ['module' => 'document', 'label' => 'New version uploaded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'business_document.status_changed' => ['module' => 'document', 'label' => 'Status changed', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'business_document.archived' => ['module' => 'document', 'label' => 'Archived', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'business_document.link_added' => ['module' => 'document', 'label' => 'Linked to a record', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'business_document.link_removed' => ['module' => 'document', 'label' => 'Unlinked from a record', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'business_document.downloaded' => ['module' => 'document', 'label' => 'Downloaded', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'business_document.viewed' => ['module' => 'document', 'label' => 'Opened', 'severity' => 'info', 'sensitive' => true, 'retention' => 'operational'],
    'business_document.download_denied' => ['module' => 'document', 'label' => 'Download refused', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'security'],

    // crm_school (CRM Schools Onboarding & KYC)
    'crm_school.created' => ['module' => 'crm_school', 'label' => 'School created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.updated' => ['module' => 'crm_school', 'label' => 'School updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.deleted' => ['module' => 'crm_school', 'label' => 'School deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.restored' => ['module' => 'crm_school', 'label' => 'School restored', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.archived' => ['module' => 'crm_school', 'label' => 'School archived', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.checklist_item_added' => ['module' => 'crm_school', 'label' => 'School checklist item added', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.checklist_item_updated' => ['module' => 'crm_school', 'label' => 'School checklist item updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.checklist_item_toggled' => ['module' => 'crm_school', 'label' => 'School checklist item toggled', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.branch_saved' => ['module' => 'crm_school', 'label' => 'School branch saved', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.branch_deleted' => ['module' => 'crm_school', 'label' => 'School branch deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.kyc_sent' => ['module' => 'crm_school', 'label' => 'School KYC link sent', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.kyc_received' => ['module' => 'crm_school', 'label' => 'School KYC submitted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school.kyc_verified' => ['module' => 'crm_school', 'label' => 'School KYC verified', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_branch.created' => ['module' => 'crm_school', 'label' => 'School branch created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_branch.updated' => ['module' => 'crm_school', 'label' => 'School branch updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_branch.deleted' => ['module' => 'crm_school', 'label' => 'School branch deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_checklist_item.created' => ['module' => 'crm_school', 'label' => 'School checklist item created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_checklist_item.updated' => ['module' => 'crm_school', 'label' => 'School checklist item updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_checklist_item.deleted' => ['module' => 'crm_school', 'label' => 'School checklist item deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_stage.created' => ['module' => 'crm_school', 'label' => 'School stage created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_stage.updated' => ['module' => 'crm_school', 'label' => 'School stage updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_stage.deleted' => ['module' => 'crm_school', 'label' => 'School stage deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_checklist_template.created' => ['module' => 'crm_school', 'label' => 'School checklist template created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_checklist_template.updated' => ['module' => 'crm_school', 'label' => 'School checklist template updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'crm_school_checklist_template.deleted' => ['module' => 'crm_school', 'label' => 'School checklist template deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // procurement
    'procurement_requisition.created' => ['module' => 'procurement', 'label' => 'Purchase requisition created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_requisition.updated' => ['module' => 'procurement', 'label' => 'Purchase requisition updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_requisition.deleted' => ['module' => 'procurement', 'label' => 'Purchase requisition deleted', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_requisition.submitted' => ['module' => 'procurement', 'label' => 'Purchase requisition submitted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_requisition.approved' => ['module' => 'procurement', 'label' => 'Purchase requisition approved', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_requisition.rejected' => ['module' => 'procurement', 'label' => 'Purchase requisition rejected', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_requisition.cancelled' => ['module' => 'procurement', 'label' => 'Purchase requisition cancelled', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_requisition.converted' => ['module' => 'procurement', 'label' => 'Purchase requisition converted to PO', 'severity' => 'info', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_order.created' => ['module' => 'procurement', 'label' => 'Purchase order created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_order.updated' => ['module' => 'procurement', 'label' => 'Purchase order updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_order.deleted' => ['module' => 'procurement', 'label' => 'Purchase order deleted', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_order.issued' => ['module' => 'procurement', 'label' => 'Purchase order issued to vendor', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_order.cancelled' => ['module' => 'procurement', 'label' => 'Purchase order cancelled', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_order.converted_to_bill' => ['module' => 'procurement', 'label' => 'Purchase order converted to vendor bill', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_receipt.created' => ['module' => 'procurement', 'label' => 'Goods/service receipt recorded', 'severity' => 'info', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_receipt.updated' => ['module' => 'procurement', 'label' => 'Goods/service receipt updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'financial'],
    'procurement_receipt.deleted' => ['module' => 'procurement', 'label' => 'Goods/service receipt deleted', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'financial'],

    // finance_tax_rule
    'finance_tax_rule.created' => ['module' => 'finance_tax_rate', 'label' => 'Tax rule created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],
    'finance_tax_rule.updated' => ['module' => 'finance_tax_rate', 'label' => 'Tax rule updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],
    'finance_tax_rule.deleted' => ['module' => 'finance_tax_rate', 'label' => 'Tax rule deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'financial'],

    // finance_import_batch
    'finance_import_batch.created' => ['module' => 'finance_journal_entry', 'label' => 'Legacy import dry-run preview created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],
    'finance_import_batch.updated' => ['module' => 'finance_journal_entry', 'label' => 'Legacy import batch updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],
    'finance_import_batch.committed' => ['module' => 'finance_journal_entry', 'label' => 'Legacy import batch committed to ledger', 'severity' => 'notice', 'sensitive' => true, 'retention' => 'financial'],
    'finance_import_batch.deleted' => ['module' => 'finance_journal_entry', 'label' => 'Legacy import preview discarded', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],

    // revenue_target_batch
    'revenue_target_batch.created' => ['module' => 'finance_fiscal_period', 'label' => 'Revenue target batch created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],
    'revenue_target_batch.updated' => ['module' => 'finance_fiscal_period', 'label' => 'Revenue target batch updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],
    'revenue_target_batch.posted' => ['module' => 'finance_fiscal_period', 'label' => 'Revenue target batch posted and locked', 'severity' => 'notice', 'sensitive' => true, 'retention' => 'financial'],
    'revenue_target_batch.deleted' => ['module' => 'finance_fiscal_period', 'label' => 'Draft revenue target batch deleted', 'severity' => 'warning', 'sensitive' => true, 'retention' => 'financial'],
    'revenue_target_allocation.created' => ['module' => 'finance_fiscal_period', 'label' => 'Revenue target allocation created', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],
    'revenue_target_allocation.updated' => ['module' => 'finance_fiscal_period', 'label' => 'Revenue target allocation updated', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],
    'revenue_target_allocation.deleted' => ['module' => 'finance_fiscal_period', 'label' => 'Revenue target allocation deleted', 'severity' => 'info', 'sensitive' => true, 'retention' => 'financial'],

    // project_task_escalation
    'project_task_escalation.created' => ['module' => 'project', 'label' => 'Task escalation created', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_task_escalation.updated' => ['module' => 'project', 'label' => 'Task escalation updated', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_task_escalation.deleted' => ['module' => 'project', 'label' => 'Task escalation deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_task_escalation.submitted' => ['module' => 'project', 'label' => 'Curated task escalated to Operations Manager', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'operational'],
    'project_task_escalation.withdrawn' => ['module' => 'project', 'label' => 'Task escalation withdrawn', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_task_escalation.reviewed' => ['module' => 'project', 'label' => 'Task escalation reviewed by Operations Manager', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'operational'],
    'project_task_escalation.pinned' => ['module' => 'project', 'label' => 'Operations monitoring item pin toggled', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],

    // project_monitoring_question
    'project_monitoring_question.created' => ['module' => 'project', 'label' => 'Operations monitoring question asked', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_monitoring_question.updated' => ['module' => 'project', 'label' => 'Operations monitoring question answered', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_monitoring_question.deleted' => ['module' => 'project', 'label' => 'Operations monitoring question deleted', 'severity' => 'info', 'sensitive' => false, 'retention' => 'operational'],
    'project_monitoring_question.asked' => ['module' => 'project', 'label' => 'Operations Manager asked a monitoring question', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'operational'],
    'project_monitoring_question.answered' => ['module' => 'project', 'label' => 'Project Lead answered a monitoring question (locked)', 'severity' => 'notice', 'sensitive' => false, 'retention' => 'operational'],
];
