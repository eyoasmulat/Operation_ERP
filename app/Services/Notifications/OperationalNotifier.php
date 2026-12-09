<?php

namespace App\Services\Notifications;

use App\Models\AttendanceCorrectionRequest;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyPlan;
use App\Models\MonthlyPlanReport;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectScopeChange;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketEscalationRule;
use App\Models\User;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Models\WeeklyPlanReport;
use App\Notifications\MeetingAssigned;
use Throwable;

/** Fire-and-forget hooks for domain services after a successful mutation. */
class OperationalNotifier
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly NotificationRecipients $recipients,
        private readonly NotificationEventPolicy $policy,
    ) {}

    public function taskAssigned(Task $task, int|string|null $previousAssigneeId, User $actor): void
    {
        if ($task->assignee_user_id === null) {
            return;
        }

        if ((int) $task->assignee_user_id === (int) $previousAssigneeId) {
            return;
        }

        $this->dispatch(
            'task.assigned',
            [
                'assignee' => $this->user($task->assignee_user_id),
                'owner' => $this->user($task->owner_user_id),
            ],
            'You were assigned a task',
            "“{$task->title}” was assigned".($actor->name ? " by {$actor->name}" : '').'.',
            route('tasks.show', $task, false),
            ['task_id' => $task->id],
        );
    }

    public function taskBlocked(Task $task): void
    {
        $this->dispatch(
            'task.blocked',
            [
                'assignee' => $this->user($task->assignee_user_id),
                'owner' => $this->user($task->owner_user_id),
            ],
            'Task blocked: '.$task->title,
            "“{$task->title}” is now blocked.",
            route('tasks.show', $task, false),
            ['task_id' => $task->id],
        );
    }

    public function taskReviewerAssigned(Task $task, int|string|null $previousReviewerId, User $actor): bool
    {
        if ($task->reviewer_user_id === null) {
            return false;
        }

        if ($previousReviewerId !== null && (int) $task->reviewer_user_id === (int) $previousReviewerId) {
            return false;
        }

        $reviewer = (int) $task->reviewer_user_id === (int) $actor->getKey()
            ? null
            : $this->user($task->reviewer_user_id);
        $owner = ($task->owner_user_id !== null && (int) $task->owner_user_id !== (int) $actor->getKey())
            ? $this->user($task->owner_user_id)
            : null;

        if (! $this->policy->isEnabled('task.reviewer_assigned')) {
            return false;
        }

        $targets = $this->policy->resolveUsers('task.reviewer_assigned', [
            'reviewer' => $reviewer,
            'owner' => $owner,
        ]);

        if ($targets === []) {
            return false;
        }

        $this->dispatcher->send(
            'task.reviewer_assigned',
            $targets,
            "You were named reviewer on {$task->task_number}",
            "“{$task->title}” was assigned to you for review and weight/category sizing".($actor->name ? " by {$actor->name}" : '').'.',
            route('tasks.show', $task, false),
            [
                'task_id' => $task->id,
                'reviewer_user_id' => (int) $task->reviewer_user_id,
            ],
        );

        return collect($targets)->contains(
            fn (User $user): bool => (int) $user->getKey() === (int) $task->reviewer_user_id
        );
    }

    public function taskSubmittedForReview(Task $task, User $actor): bool
    {
        if ($task->reviewer_user_id === null) {
            return false;
        }

        $reviewer = (int) $task->reviewer_user_id === (int) $actor->getKey()
            ? null
            : $this->user($task->reviewer_user_id);
        $owner = ($task->owner_user_id !== null && (int) $task->owner_user_id !== (int) $actor->getKey())
            ? $this->user($task->owner_user_id)
            : null;

        if (! $this->policy->isEnabled('task.submitted_for_review')) {
            return false;
        }

        $targets = $this->policy->resolveUsers('task.submitted_for_review', [
            'reviewer' => $reviewer,
            'owner' => $owner,
        ]);

        if ($targets === []) {
            return false;
        }

        $unsizedNote = ($task->weight_source === null && ! $task->subtasks()->exists())
            ? ' Category and weight have not been sized yet.'
            : '';

        $this->dispatcher->send(
            'task.submitted_for_review',
            $targets,
            "Task submitted for review: {$task->task_number}",
            "“{$task->title}” was submitted for review".($actor->name ? " by {$actor->name}" : '').".{$unsizedNote}",
            route('tasks.show', $task, false),
            ['task_id' => $task->id],
        );

        return collect($targets)->contains(
            fn (User $user): bool => (int) $user->getKey() === (int) $task->reviewer_user_id
        );
    }

    public function taskReviewDecided(Task $task, string $decision, ?string $reason, User $actor): void
    {
        if (! in_array($decision, ['reviewed', 'approved', 'returned', 'rejected'], true)) {
            return;
        }

        $assignee = ($task->assignee_user_id !== null && (int) $task->assignee_user_id !== (int) $actor->getKey())
            ? $this->user($task->assignee_user_id)
            : null;
        $owner = ($task->owner_user_id !== null && (int) $task->owner_user_id !== (int) $actor->getKey())
            ? $this->user($task->owner_user_id)
            : null;

        $by = $actor->name ? " by {$actor->name}" : '';
        $reasonSuffix = ($reason !== null && trim($reason) !== '') ? ': '.trim($reason) : '.';

        [$title, $body] = match ($decision) {
            'approved' => [
                "Task approved: {$task->task_number}",
                "“{$task->title}” was approved{$by}.",
            ],
            'reviewed' => [
                "Task reviewed: {$task->task_number}",
                "“{$task->title}” passed review{$by}.",
            ],
            'returned' => [
                "Task returned for changes: {$task->task_number}",
                "“{$task->title}” was returned{$by}{$reasonSuffix}",
            ],
            default => [
                "Task review rejected: {$task->task_number}",
                "“{$task->title}” was rejected{$by}{$reasonSuffix}",
            ],
        };

        $this->dispatch(
            'task.review_decided',
            [
                'assignee' => $assignee,
                'owner' => $owner,
            ],
            $title,
            $body,
            route('tasks.show', $task, false),
            [
                'task_id' => $task->id,
                'decision' => $decision,
            ],
        );
    }

    public function ticketAssigned(Ticket $ticket, int|string|null $previousOwnerId, User $actor): void
    {
        if ($ticket->owner_user_id === null) {
            return;
        }

        if ((int) $ticket->owner_user_id === (int) $previousOwnerId) {
            return;
        }

        $this->dispatch(
            'ticket.assigned',
            [
                'owner' => $this->user($ticket->owner_user_id),
                'reporter' => $this->user($ticket->reporter_user_id),
                'reviewer' => $this->user($ticket->reviewer_user_id),
            ],
            'Ticket assigned to you',
            "Ticket {$ticket->ticket_number} “{$ticket->title}” was assigned".($actor->name ? " by {$actor->name}" : '').'.',
            route('tickets.show', $ticket, false),
            ['ticket_id' => $ticket->id],
        );
    }

    /**
     * @param  list<User>  $assignees
     */
    public function ticketAssigneesAdded(Ticket $ticket, array $assignees, User $actor): void
    {
        $this->dispatch(
            'ticket.assigned',
            ['assignee' => $assignees],
            'Ticket assigned to you',
            "Ticket {$ticket->ticket_number} “{$ticket->title}” was assigned".($actor->name ? " by {$actor->name}" : '').'.',
            route('tickets.show', $ticket, false),
            ['ticket_id' => $ticket->id],
        );
    }

    public function ticketCritical(Ticket $ticket): void
    {
        $this->dispatch(
            'ticket.critical',
            [
                'owner' => $this->user($ticket->owner_user_id),
                'reporter' => $this->user($ticket->reporter_user_id),
                'reviewer' => $this->user($ticket->reviewer_user_id),
            ],
            'Critical ticket: '.$ticket->title,
            "Ticket {$ticket->ticket_number} “{$ticket->title}” is marked critical.",
            route('tickets.show', $ticket, false),
            ['ticket_id' => $ticket->id],
        );
    }

    public function ticketBlocked(Ticket $ticket): void
    {
        $this->dispatch(
            'ticket.blocked',
            [
                'owner' => $this->user($ticket->owner_user_id),
                'reporter' => $this->user($ticket->reporter_user_id),
                'reviewer' => $this->user($ticket->reviewer_user_id),
            ],
            'Ticket blocked: '.$ticket->title,
            "Ticket {$ticket->ticket_number} is now blocked.",
            route('tickets.show', $ticket, false),
            ['ticket_id' => $ticket->id],
        );
    }

    public function ticketSlaBreached(Ticket $ticket, string $breachKind = 'SLA'): void
    {
        $this->dispatch(
            'ticket.sla_breached',
            [
                'owner' => $this->user($ticket->owner_user_id),
                'reporter' => $this->user($ticket->reporter_user_id),
                'reviewer' => $this->user($ticket->reviewer_user_id),
            ],
            'Ticket SLA breached: '.$ticket->title,
            "Ticket {$ticket->ticket_number} has breached its {$breachKind} target.",
            route('tickets.show', $ticket, false),
            ['ticket_id' => $ticket->id],
        );
    }

    public function ticketSlaWarning(Ticket $ticket, string $warningKind = 'SLA'): void
    {
        $assignees = $ticket->relationLoaded('assignees')
            ? $ticket->assignees->all()
            : $ticket->assignees()->get()->all();

        $this->dispatch(
            'ticket.sla_warning',
            [
                'owner' => $this->user($ticket->owner_user_id),
                'assignee' => $assignees,
                'reporter' => $this->user($ticket->reporter_user_id),
                'reviewer' => $this->user($ticket->reviewer_user_id),
            ],
            'Ticket SLA nearing breach: '.$ticket->title,
            "Ticket {$ticket->ticket_number} is approaching its {$warningKind} deadline.",
            route('tickets.show', $ticket, false),
            ['ticket_id' => $ticket->id, 'warning_kind' => $warningKind],
        );
    }

    /**
     * @param  list<User>  $recipients
     */
    public function ticketCommentMentioned(Ticket $ticket, array $recipients, User $actor): void
    {
        if ($recipients === []) {
            return;
        }

        $this->dispatcher->send(
            'ticket.mentioned',
            $recipients,
            "You were mentioned on {$ticket->ticket_number}",
            ($actor->name ?: 'A team member')." mentioned you in an internal note on “{$ticket->title}”.",
            route('tickets.show', $ticket, false),
            ['ticket_id' => $ticket->id, 'mentioned_by' => $actor->id],
        );
    }

    public function ticketResolved(Ticket $ticket, ?User $actor = null): void
    {
        $this->dispatch(
            'ticket.resolved',
            [
                'reporter' => $this->user($ticket->reporter_user_id),
                'owner' => $this->user($ticket->owner_user_id),
                'reviewer' => $this->user($ticket->reviewer_user_id),
            ],
            "Ticket resolved: {$ticket->ticket_number}",
            "Ticket {$ticket->ticket_number} “{$ticket->title}” has been resolved.",
            route('tickets.show', $ticket, false),
            ['ticket_id' => $ticket->id, 'resolved_by' => $actor?->id],
        );
    }

    /**
     * @param  list<User>  $recipients
     */
    public function ticketEscalated(Ticket $ticket, TicketEscalationRule $rule, array $recipients): void
    {
        if ($recipients === []) {
            return;
        }

        $eventKey = $rule->trigger_type === TicketEscalationRule::TRIGGER_CRITICAL_CREATED
            ? 'ticket.critical'
            : 'ticket.sla_breached';

        $this->dispatcher->send(
            $eventKey,
            $recipients,
            "Ticket escalated ({$rule->name}): {$ticket->title}",
            "Ticket {$ticket->ticket_number} triggered escalation rule \"{$rule->name}\".",
            route('tickets.show', $ticket, false),
            ['ticket_id' => $ticket->id, 'escalation_rule_id' => $rule->id],
        );
    }

    public function projectAtRiskOrHold(Project $project): void
    {
        $this->dispatch(
            'project.at_risk',
            ['project_leads' => $this->recipients->projectLeads($project)],
            'Project '.$project->status.': '.$project->name,
            "Project “{$project->name}” moved to {$project->status}.",
            route('projects.show', $project, false),
            ['project_id' => $project->id],
        );
    }

    public function leaveSubmitted(LeaveRequest $request): void
    {
        if ($request->status !== LeaveRequest::PENDING) {
            return;
        }

        $employee = EmployeeProfile::query()->find($request->employee_profile_id);
        $name = $employee?->full_name ?? 'An employee';

        $this->dispatch(
            'approval.leave',
            [
                'reporting_manager' => $this->recipients->managerOf($employee),
            ],
            'Leave approval needed',
            "{$name} submitted leave that needs your approval.",
            route('leave.show', $request, false),
            ['leave_request_id' => $request->id],
        );
    }

    public function leaveDecided(LeaveRequest $request, string $decision): void
    {
        $employee = EmployeeProfile::query()->find($request->employee_profile_id);
        $label = $decision === LeaveRequest::APPROVED ? 'approved' : 'rejected';

        $this->dispatch(
            'leave.decided',
            [
                'requester' => $this->user($employee?->user_id) ?? $this->user($request->requested_by),
                'reporting_manager' => $this->recipients->managerOf($employee),
            ],
            'Leave request '.$label,
            'Your leave request was '.$label.'.',
            route('leave.show', $request, false),
            ['leave_request_id' => $request->id, 'decision' => $label],
        );
    }

    public function attendanceCorrectionRequested(AttendanceCorrectionRequest $request, EmployeeProfile $employee): void
    {
        $this->dispatch(
            'approval.attendance_correction',
            ['reporting_manager' => $this->recipients->managerOf($employee)],
            'Attendance correction awaiting review',
            ($employee->full_name ?? 'An employee').' requested an attendance correction.',
            route('attendance.corrections.index', absolute: false),
            ['correction_id' => $request->id],
        );
    }

    public function scopeChangeRequested(Project $project, ProjectScopeChange $change): void
    {
        $this->dispatch(
            'approval.scope_change',
            ['project_leads' => $this->recipients->projectLeads($project)],
            'Scope change needs approval',
            "“{$change->title}” on {$project->name} is waiting for a decision.",
            route('projects.show', $project, false),
            ['scope_change_id' => $change->id],
        );
    }

    public function weeklyPlanSubmitted(WeeklyPlan $plan): void
    {
        $this->dispatch(
            'approval.weekly_plan',
            ['plan_reviewers' => $this->recipients->weeklyPlanReviewers($plan)],
            'Weekly plan awaiting approval',
            "Plan {$plan->plan_number} “{$plan->title}” was submitted for approval.",
            route('weekly-plans.show', $plan, false),
            ['weekly_plan_id' => $plan->id],
        );
    }

    public function weeklyCommitmentSubmitted(WeeklyCommitment $commitment, WeeklyPlan $plan): void
    {
        $this->dispatch(
            'approval.weekly_commitment',
            ['plan_reviewers' => $this->recipients->weeklyPlanReviewers($plan)],
            'Commitment awaiting review',
            "“{$commitment->title}” on plan {$plan->plan_number} was submitted for review.",
            route('weekly-plans.show', $plan, false),
            ['commitment_id' => $commitment->id],
        );
    }

    public function weeklyReportSubmitted(WeeklyPlanReport $report): void
    {
        $this->dispatch(
            'approval.weekly_report',
            [
                'plan_reviewers' => $this->recipients->usersByIds($report->reviewer_user_id),
                'reviewer' => $this->user($report->reviewer_user_id),
            ],
            'Weekly report awaiting review',
            'A weekly plan report was submitted and needs review.',
            route('weekly-plans.review', absolute: false),
            ['report_id' => $report->id],
        );
    }

    public function deliverableAwaitingReview(Project $project, ProjectDeliverable $deliverable): void
    {
        $this->dispatch(
            'deliverable.awaiting_review',
            ['project_leads' => $this->recipients->projectLeads($project)],
            'Deliverable awaiting review',
            "“{$deliverable->title}” on {$project->name} was marked delivered.",
            route('projects.show', $project, false),
            ['deliverable_id' => $deliverable->id],
        );
    }

    public function employeeCreated(EmployeeProfile $employee): void
    {
        $this->dispatch(
            'employee.created',
            ['reporting_manager' => $this->recipients->managerOf($employee)],
            'New team member: '.$employee->full_name,
            "{$employee->full_name} was added to the employee directory with you as reporting manager.",
            route('employees.show', $employee, false),
            ['employee_profile_id' => $employee->id],
        );
    }

    public function accessGranted(User $subject, string $summary, ?User $actor = null, ?string $url = null): void
    {
        if ($actor !== null && (int) $actor->getKey() === (int) $subject->getKey()) {
            return;
        }

        $this->dispatch(
            'access.granted',
            ['subject' => $subject],
            'Access granted',
            $summary,
            $url ?? route('access.users.show', $subject, false),
            ['user_id' => $subject->id],
        );
    }

    public function accessRevoked(User $subject, string $summary, ?User $actor = null, ?string $url = null): void
    {
        if ($actor !== null && (int) $actor->getKey() === (int) $subject->getKey()) {
            return;
        }

        $this->dispatch(
            'access.revoked',
            ['subject' => $subject],
            'Access changed',
            $summary,
            $url ?? route('access.users.show', $subject, false),
            ['user_id' => $subject->id],
        );
    }

    public function isCriticalTicket(Ticket $ticket): bool
    {
        return $ticket->priority === 'critical' || $ticket->severity === 'critical';
    }

    /**
     * @param  iterable<int, User|null>  $recipients
     */
    public function meetingAssigned(Meeting $meeting, iterable $recipients, User $actor): void
    {
        $users = collect($recipients)
            ->filter(fn ($u): bool => $u instanceof User && $u->getKey() !== null)
            ->unique(fn (User $u): int => (int) $u->getKey())
            ->values();

        if ($users->isEmpty()) {
            return;
        }

        foreach ($users as $user) {
            try {
                $user->notify(new MeetingAssigned($meeting, $actor, false));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * @param  iterable<int, User|null>  $recipients
     */
    public function meetingUpdated(Meeting $meeting, iterable $recipients, User $actor): void
    {
        $users = collect($recipients)
            ->filter(fn ($u): bool => $u instanceof User && $u->getKey() !== null)
            ->unique(fn (User $u): int => (int) $u->getKey())
            ->values();

        if ($users->isEmpty()) {
            return;
        }

        foreach ($users as $user) {
            try {
                $user->notify(new MeetingAssigned($meeting, $actor, true));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * @param  array<string, User|list<User>|null>  $candidates
     * @param  array<string, mixed>  $meta
     */
    private function dispatch(
        string $eventKey,
        array $candidates,
        string $title,
        string $body,
        ?string $url = null,
        array $meta = [],
    ): void {
        $this->dispatcher->send(
            $eventKey,
            $this->policy->resolveUsers($eventKey, $candidates),
            $title,
            $body,
            $url,
            $meta,
        );
    }

    public function monthlyPlanSubmitted(MonthlyPlan $plan): void
    {
        $this->dispatch(
            'approval.monthly_plan',
            ['plan_reviewers' => $this->recipients->monthlyPlanReviewers($plan)],
            'Monthly plan awaiting approval',
            "Plan {$plan->plan_number} “{$plan->title}” was submitted for approval.",
            route('monthly-plans.show', $plan, false),
            ['monthly_plan_id' => $plan->id],
        );
    }

    public function monthlyCommitmentSubmitted(MonthlyCommitment $commitment, MonthlyPlan $plan): void
    {
        $this->dispatch(
            'approval.monthly_commitment',
            ['plan_reviewers' => $this->recipients->monthlyPlanReviewers($plan)],
            'Commitment awaiting review',
            "“{$commitment->title}” on plan {$plan->plan_number} was submitted for review.",
            route('monthly-plans.show', $plan, false),
            ['commitment_id' => $commitment->id],
        );
    }

    public function monthlyReportSubmitted(MonthlyPlanReport $report): void
    {
        $this->dispatch(
            'approval.monthly_report',
            [
                'plan_reviewers' => $this->recipients->usersByIds($report->reviewer_user_id),
                'reviewer' => $this->user($report->reviewer_user_id),
            ],
            'Monthly report awaiting review',
            'A monthly plan report was submitted and needs review.',
            route('monthly-plans.review', absolute: false),
            ['report_id' => $report->id],
        );
    }

    private function user(int|string|null $id): ?User
    {
        if ($id === null || $id === '') {
            return null;
        }

        return User::query()->find($id);
    }
}
