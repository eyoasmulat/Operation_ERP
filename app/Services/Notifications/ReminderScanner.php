<?php

namespace App\Services\Notifications;

use App\Models\BusinessDocument;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\EmployeeTrainingRecord;
use App\Models\InventoryAssignment;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\NotificationEscalationRule;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\Role;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Services\Inventory\InventoryNotifier;
use App\Services\Performance\PerformanceReminderScanner;

class ReminderScanner
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly NotificationRecipients $recipients,
        private readonly NotificationEventPolicy $policy,
    ) {}

    public function run(): int
    {
        $sent = 0;
        $sent += $this->taskDeadlines();
        $sent += $this->overdueTasks();
        $sent += $this->deliverables();
        $sent += $this->meetings();
        $sent += $this->meetingActions();
        $sent += $this->missedWeekly();
        $sent += $this->documentExpiry();
        $sent += $this->controlledDocuments();
        $sent += $this->escalations();
        $sent += $this->overdueInventoryAssignments();
        $sent += app(PerformanceReminderScanner::class)->run();

        return $sent;
    }

    private function overdueInventoryAssignments(): int
    {
        $eventKey = 'inventory.asset.overdue_return';

        if (! $this->policy->isEnabled($eventKey)) {
            return 0;
        }

        $today = now()->toDateString();
        $count = 0;

        InventoryAssignment::query()
            ->with(['employee.user', 'item.warehouse'])
            ->whereNull('returned_at')
            ->whereNotNull('expected_return_at')
            ->whereDate('expected_return_at', '<', $today)
            ->orderBy('id')
            ->chunkById(100, function ($assignments) use (&$count, $today): void {
                foreach ($assignments as $assignment) {
                    app(InventoryNotifier::class)->assetOverdue($assignment, $today);
                    $count++;
                }
            });

        return $count;
    }

    private function taskDeadlines(): int
    {
        if (! $this->policy->isEnabled('task.due_soon')) {
            return 0;
        }

        $days = (int) config('notifications.reminders.task_due_soon_days', 3);
        $today = now()->toDateString();
        $until = now()->addDays($days)->toDateString();
        $closed = (array) config('tasks.statuses.closed', []);
        $count = 0;

        Task::query()
            ->whereNotNull('due_date')
            ->whereNotNull('assignee_user_id')
            ->whereNotIn('status', $closed)
            ->whereDate('due_date', '>=', $today)
            ->whereDate('due_date', '<=', $until)
            ->orderBy('id')
            ->chunkById(100, function ($tasks) use (&$count, $today): void {
                foreach ($tasks as $task) {
                    if ($task->due_date->toDateString() < $today) {
                        continue;
                    }

                    $users = $this->policy->resolveUsers('task.due_soon', [
                        'assignee' => $this->user($task->assignee_user_id),
                        'owner' => $this->user($task->owner_user_id),
                    ]);
                    $this->dispatcher->send(
                        'task.due_soon',
                        $users,
                        'Task due soon: '.$task->title,
                        "“{$task->title}” is due on {$task->due_date->toDateString()}.",
                        route('tasks.show', $task, false),
                        ['task_id' => $task->id],
                        Task::class,
                        $task->id,
                        'task.due_soon:'.$task->id.':'.$today,
                    );
                    $count++;
                }
            });

        return $count;
    }

    private function overdueTasks(): int
    {
        if (! $this->policy->isEnabled('task.overdue')) {
            return 0;
        }

        $closed = (array) config('tasks.statuses.closed', []);
        $today = now()->toDateString();
        $count = 0;

        Task::query()
            ->whereNotNull('due_date')
            ->whereNotNull('assignee_user_id')
            ->whereNotIn('status', $closed)
            ->whereDate('due_date', '<', $today)
            ->orderBy('id')
            ->chunkById(100, function ($tasks) use (&$count, $today): void {
                foreach ($tasks as $task) {
                    $users = $this->policy->resolveUsers('task.overdue', [
                        'assignee' => $this->user($task->assignee_user_id),
                        'owner' => $this->user($task->owner_user_id),
                    ]);
                    $this->dispatcher->send(
                        'task.overdue',
                        $users,
                        'Overdue task: '.$task->title,
                        "“{$task->title}” was due on {$task->due_date->toDateString()} and is still open.",
                        route('tasks.show', $task, false),
                        ['task_id' => $task->id],
                        Task::class,
                        $task->id,
                        'task.overdue:'.$task->id.':'.$today,
                    );
                    $count++;
                }
            });

        return $count;
    }

    private function deliverables(): int
    {
        $today = now()->toDateString();
        $count = 0;

        ProjectDeliverable::query()
            ->with('project')
            ->where('status', '!=', ProjectDeliverable::ACCEPTED)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $today)
            ->orderBy('id')
            ->chunkById(100, function ($rows) use (&$count, $today): void {
                foreach ($rows as $deliverable) {
                    $project = $deliverable->project;

                    if ($project === null) {
                        continue;
                    }

                    $this->dispatcher->send(
                        'deliverable.awaiting_review',
                        $this->recipients->projectLeads($project),
                        'Deliverable due / overdue: '.$deliverable->title,
                        "“{$deliverable->title}” on {$project->name} needs attention (due {$deliverable->due_date->toDateString()}).",
                        route('projects.show', $project, false),
                        ['deliverable_id' => $deliverable->id],
                        ProjectDeliverable::class,
                        $deliverable->id,
                        'deliverable.due:'.$deliverable->id.':'.$today,
                    );
                    $count++;
                }
            });

        return $count;
    }

    private function meetings(): int
    {
        $hours = (int) config('notifications.reminders.meeting_within_hours', 24);
        $from = now();
        $until = now()->addHours($hours);
        $today = now()->toDateString();
        $count = 0;

        Meeting::query()
            ->with('participants')
            ->whereNotIn('status', (array) config('meetings.statuses.closed', ['completed', 'cancelled']))
            ->whereBetween('starts_at', [$from, $until])
            ->orderBy('id')
            ->chunkById(50, function ($meetings) use (&$count, $today): void {
                foreach ($meetings as $meeting) {
                    $ids = collect($meeting->participants->pluck('user_id')->all())
                        ->push($meeting->organizer_user_id)
                        ->filter()
                        ->unique()
                        ->all();
                    $users = $this->recipients->usersByIds(...$ids);
                    $when = $meeting->starts_at?->timezone(config('app.timezone'))->format('Y-m-d H:i');

                    $this->dispatcher->send(
                        'meeting.reminder',
                        $users,
                        'Meeting soon: '.$meeting->title,
                        "“{$meeting->title}” starts at {$when}.",
                        route('meetings.show', $meeting, false),
                        ['meeting_id' => $meeting->id],
                        Meeting::class,
                        $meeting->id,
                        'meeting.reminder:'.$meeting->id.':'.$today,
                    );
                    $count++;
                }
            });

        return $count;
    }

    private function meetingActions(): int
    {
        $days = (int) config('notifications.reminders.action_item_due_soon_days', 3);
        $until = now()->addDays($days)->toDateString();
        $today = now()->toDateString();
        $terminal = (array) config('meetings.action_item_terminal', []);
        $count = 0;

        MeetingActionItem::query()
            ->with('meeting')
            ->whereNotNull('owner_user_id')
            ->whereNotNull('due_date')
            ->whereNotIn('status', $terminal)
            ->whereDate('due_date', '<=', $until)
            ->orderBy('id')
            ->chunkById(100, function ($items) use (&$count, $today): void {
                foreach ($items as $item) {
                    $meeting = $item->meeting;
                    $users = $this->recipients->usersByIds($item->owner_user_id);
                    $label = $item->due_date->toDateString() < $today ? 'overdue' : 'due soon';

                    $this->dispatcher->send(
                        'meeting.action_outstanding',
                        $users,
                        "Meeting action {$label}: ".$item->title,
                        "“{$item->title}” is {$label} (due {$item->due_date->toDateString()}).",
                        $meeting ? route('meetings.show', $meeting, false) : null,
                        ['action_item_id' => $item->id],
                        MeetingActionItem::class,
                        $item->id,
                        'meeting.action:'.$item->id.':'.$today,
                    );
                    $count++;
                }
            });

        return $count;
    }

    private function missedWeekly(): int
    {
        $today = now()->toDateString();
        $count = 0;

        WeeklyCommitment::query()
            ->with('plan')
            ->where('status', 'missed')
            ->whereDate('updated_at', '>=', now()->subDays(2)->toDateString())
            ->orderBy('id')
            ->chunkById(100, function ($rows) use (&$count, $today): void {
                foreach ($rows as $commitment) {
                    $plan = $commitment->plan;

                    if ($plan === null) {
                        continue;
                    }

                    $users = $this->recipients->usersByIds($commitment->assignee_user_id, $plan->owner_user_id, $plan->reviewer_user_id);
                    $this->dispatcher->send(
                        'weekly.missed_submission',
                        $users,
                        'Missed weekly commitment: '.$commitment->title,
                        "“{$commitment->title}” on plan {$plan->plan_number} was marked missed.",
                        route('weekly-plans.show', $plan, false),
                        ['commitment_id' => $commitment->id],
                        WeeklyCommitment::class,
                        $commitment->id,
                        'weekly.missed:'.$commitment->id.':'.$today,
                    );
                    $count++;
                }
            });

        WeeklyPlan::query()
            ->where('status', 'active')
            ->whereDate('period_end', '<', $today)
            ->orderBy('id')
            ->chunkById(50, function ($plans) use (&$count, $today): void {
                foreach ($plans as $plan) {
                    $users = $this->recipients->usersByIds($plan->owner_user_id, $plan->reviewer_user_id);
                    $this->dispatcher->send(
                        'weekly.missed_submission',
                        $users,
                        'Weekly plan past period: '.$plan->title,
                        "Plan {$plan->plan_number} ended on {$plan->period_end->toDateString()} and is still active — close or submit outstanding work.",
                        route('weekly-plans.show', $plan, false),
                        ['weekly_plan_id' => $plan->id],
                        WeeklyPlan::class,
                        $plan->id,
                        'weekly.plan_past_due:'.$plan->id.':'.$today,
                    );
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Controlled business documents: warns the owner and the reviewer before a document expires or falls due for
     * review, and keeps reminding once a day until it is renewed, re-dated or archived. Reminders stop two weeks after
     * the date so a forgotten document does not nag forever. One reminder per person, document, kind and day.
     */
    private function controlledDocuments(): int
    {
        if (! $this->policy->isEnabled('document.controlled_expiry')) {
            return 0;
        }

        $today = now()->toDateString();
        $expiryUntil = now()->addDays((int) config('documents.reminders.expiry_days', 30))->toDateString();
        $reviewUntil = now()->addDays((int) config('documents.reminders.review_days', 14))->toDateString();
        $cutoff = now()->subDays(14)->toDateString();
        $count = 0;

        BusinessDocument::query()
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->whereDate('expires_on', '<=', $expiryUntil)->whereDate('expires_on', '>=', $cutoff))
                ->orWhere(fn ($w) => $w->whereDate('review_due_on', '<=', $reviewUntil)->whereDate('review_due_on', '>=', $cutoff)))
            ->orderBy('id')
            ->chunkById(100, function ($documents) use (&$count, $today, $expiryUntil, $reviewUntil, $cutoff): void {
                foreach ($documents as $doc) {
                    $users = array_filter([
                        $doc->owner_id ? User::query()->find($doc->owner_id) : null,
                        $doc->reviewer_user_id ? User::query()->find($doc->reviewer_user_id) : null,
                    ]);

                    $dates = [
                        'expiry' => [$doc->expires_on?->toDateString(), $expiryUntil, 'expires', 'expired'],
                        'review' => [$doc->review_due_on?->toDateString(), $reviewUntil, 'is due for review', 'was due for review'],
                    ];

                    foreach ($dates as $kind => [$date, $until, $soon, $past]) {
                        if ($date === null || $date > $until || $date < $cutoff) {
                            continue;
                        }

                        $late = $date < $today;

                        $this->dispatcher->send(
                            'document.controlled_expiry',
                            $users,
                            ($kind === 'expiry' ? 'Document ' : 'Review ').($late ? ($kind === 'expiry' ? 'expired' : 'overdue') : ($kind === 'expiry' ? 'expiring soon' : 'due soon')).": {$doc->document_number}",
                            "“{$doc->title}” ".($late ? $past : $soon)." on {$date}.",
                            route('documents.show', $doc, false),
                            ['document_id' => $doc->id, 'kind' => $kind],
                            BusinessDocument::class,
                            $doc->id,
                            "document.controlled:{$doc->id}:{$kind}:{$date}:{$today}",
                        );
                        $count++;
                    }
                }
            });

        return $count;
    }

    private function documentExpiry(): int
    {
        $days = (int) config('notifications.reminders.document_expiry_days', 30);
        $until = now()->addDays($days)->toDateString();
        $today = now()->toDateString();
        $count = 0;

        EmployeeDocument::query()
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', $until)
            ->orderBy('id')
            ->chunkById(100, function ($docs) use (&$count, $today): void {
                foreach ($docs as $doc) {
                    $profile = EmployeeProfile::query()->find($doc->employee_profile_id);
                    $users = array_filter([
                        $profile?->user_id ? User::query()->find($profile->user_id) : null,
                        $this->recipients->managerOf($profile),
                    ]);
                    $state = $doc->expires_on->toDateString() < $today ? 'expired' : 'expiring soon';

                    $this->dispatcher->send(
                        'document.expiry',
                        $users,
                        "Document {$state}: ".$doc->title,
                        "“{$doc->title}” {$state} ({$doc->expires_on->toDateString()}).",
                        $profile ? route('employees.show', $profile, false) : null,
                        ['document_id' => $doc->id],
                        EmployeeDocument::class,
                        $doc->id,
                        'document.expiry:'.$doc->id.':'.$today,
                    );
                    $count++;
                }
            });

        EmployeeTrainingRecord::query()
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', $until)
            ->orderBy('id')
            ->chunkById(100, function ($rows) use (&$count, $today): void {
                foreach ($rows as $record) {
                    $profile = EmployeeProfile::query()->find($record->employee_profile_id);
                    $users = array_filter([
                        $profile?->user_id ? User::query()->find($profile->user_id) : null,
                        $this->recipients->managerOf($profile),
                    ]);
                    $state = $record->expires_on->toDateString() < $today ? 'expired' : 'expiring soon';

                    $this->dispatcher->send(
                        'document.expiry',
                        $users,
                        "Training/qualification {$state}: ".$record->title,
                        "“{$record->title}” {$state} ({$record->expires_on->toDateString()}).",
                        $profile ? route('employees.show', $profile, false) : null,
                        ['training_id' => $record->id],
                        EmployeeTrainingRecord::class,
                        $record->id,
                        'training.expiry:'.$record->id.':'.$today,
                    );
                    $count++;
                }
            });

        return $count;
    }

    private function escalations(): int
    {
        $rules = NotificationEscalationRule::query()->where('is_active', true)->orderBy('level')->get();

        if ($rules->isEmpty()) {
            return 0;
        }

        $count = 0;
        $today = now()->toDateString();

        foreach ($rules as $rule) {
            $since = now()->subHours((int) $rule->delay_hours);
            $recipients = $this->escalationRecipients($rule);

            if ($recipients === []) {
                continue;
            }

            if ($rule->event_key === 'task.overdue') {
                $closed = (array) config('tasks.statuses.closed', []);
                Task::query()
                    ->whereNotNull('due_date')
                    ->whereNotIn('status', $closed)
                    ->where('due_date', '<', $since->toDateString())
                    ->orderBy('id')
                    ->chunkById(50, function ($tasks) use ($rule, $recipients, &$count, $today): void {
                        foreach ($tasks as $task) {
                            $this->dispatcher->send(
                                'escalation',
                                $recipients,
                                'Escalation L'.$rule->level.': overdue task '.$task->title,
                                "Task “{$task->title}” has been overdue past the configured delay.",
                                route('tasks.show', $task, false),
                                ['task_id' => $task->id, 'rule_id' => $rule->id],
                                Task::class,
                                $task->id,
                                'escalation:'.$rule->id.':task:'.$task->id.':'.$today,
                                (int) $rule->level,
                            );
                            $count++;
                        }
                    });
            }

            if ($rule->event_key === 'project.at_risk') {
                Project::query()
                    ->whereIn('status', ['at_risk', 'on_hold'])
                    ->where('updated_at', '<=', $since)
                    ->orderBy('id')
                    ->chunkById(50, function ($projects) use ($rule, $recipients, &$count, $today): void {
                        foreach ($projects as $project) {
                            $this->dispatcher->send(
                                'escalation',
                                $recipients,
                                'Escalation L'.$rule->level.': project '.$project->name,
                                "Project “{$project->name}” has stayed {$project->status} past the configured delay.",
                                route('projects.show', $project, false),
                                ['project_id' => $project->id, 'rule_id' => $rule->id],
                                Project::class,
                                $project->id,
                                'escalation:'.$rule->id.':project:'.$project->id.':'.$today,
                                (int) $rule->level,
                            );
                            $count++;
                        }
                    });
            }

            if ($rule->event_key === 'ticket.critical') {
                Ticket::query()
                    ->where(function ($q): void {
                        $q->where('priority', 'critical')->orWhere('severity', 'critical');
                    })
                    ->whereNotIn('status', (array) config('tickets.statuses.closed', []))
                    ->where('updated_at', '<=', $since)
                    ->orderBy('id')
                    ->chunkById(50, function ($tickets) use ($rule, $recipients, &$count, $today): void {
                        foreach ($tickets as $ticket) {
                            $this->dispatcher->send(
                                'escalation',
                                $recipients,
                                'Escalation L'.$rule->level.': critical ticket '.$ticket->title,
                                "Critical ticket “{$ticket->title}” remains open past the configured delay.",
                                route('tickets.show', $ticket, false),
                                ['ticket_id' => $ticket->id, 'rule_id' => $rule->id],
                                Ticket::class,
                                $ticket->id,
                                'escalation:'.$rule->id.':ticket:'.$ticket->id.':'.$today,
                                (int) $rule->level,
                            );
                            $count++;
                        }
                    });
            }
        }

        return $count;
    }

    /** @return list<User> */
    private function escalationRecipients(NotificationEscalationRule $rule): array
    {
        if ($rule->recipient_type === 'user') {
            return $this->recipients->usersByIds($rule->recipient_id);
        }

        if ($rule->recipient_type === 'role') {
            $role = Role::query()->find($rule->recipient_id);

            if ($role === null) {
                return [];
            }

            return $role->users()->get()->all();
        }

        return [];
    }

    private function user(int|string|null $id): ?User
    {
        if ($id === null || $id === '') {
            return null;
        }

        return User::query()->find($id);
    }
}
