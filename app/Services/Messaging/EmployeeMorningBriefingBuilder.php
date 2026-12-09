<?php

namespace App\Services\Messaging;

use App\Enums\Finance\ExpenseStatus;
use App\Models\Activity;
use App\Models\FinanceExpense;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\ProjectTaskEscalation;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Projects\ProjectTaskEscalationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds a personalized, permission-scoped "Good morning" briefing for one employee:
 * their own tasks (Overdue, Due Today, High/Critical In Progress) plus role-appropriate
 * essentials (Today's Meetings, Assigned Tickets, CRM Follow-Ups, and Manager Approvals).
 */
final class EmployeeMorningBriefingBuilder
{
    public function __construct(
        private readonly ProjectTaskEscalationService $escalations,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, CarbonImmutable $now): array
    {
        $today = $now->toDateString();
        $maxItems = (int) config('messaging.morning_briefing.max_items_per_section', 5);
        $closedTaskStatuses = array_values(array_unique([
            ...(array) config('tasks.statuses.closed', ['completed', 'cancelled']),
            (string) config('tasks.statuses.completed', 'completed'),
        ]));

        // 1. Overdue Tasks
        $overdueQuery = Task::query()
            ->where('assignee_user_id', $user->getKey())
            ->whereNotIn('status', $closedTaskStatuses)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today);

        $overdueCount = (clone $overdueQuery)->count();
        $overdueTasks = (clone $overdueQuery)
            ->orderBy('due_date')
            ->limit($maxItems)
            ->get(['id', 'task_number', 'title', 'priority', 'due_date']);

        // 2. Due Today Tasks
        $dueTodayQuery = Task::query()
            ->where('assignee_user_id', $user->getKey())
            ->whereNotIn('status', $closedTaskStatuses)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '=', $today);

        $dueTodayCount = (clone $dueTodayQuery)->count();
        $dueTodayTasks = (clone $dueTodayQuery)
            ->orderByRaw("CASE priority WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
            ->limit($maxItems)
            ->get(['id', 'task_number', 'title', 'priority', 'due_date']);

        // 3. High / Critical In-Progress (excluding already listed overdue / due-today)
        $seenTaskIds = $overdueTasks->pluck('id')->merge($dueTodayTasks->pluck('id'))->all();
        $highInProgressQuery = Task::query()
            ->where('assignee_user_id', $user->getKey())
            ->whereIn('priority', ['high', 'critical'])
            ->where('status', 'in_progress')
            ->when($seenTaskIds !== [], fn (Builder $q) => $q->whereNotIn('id', $seenTaskIds));

        $highInProgressCount = (clone $highInProgressQuery)->count();
        $highInProgressTasks = (clone $highInProgressQuery)
            ->orderByRaw("CASE priority WHEN 'critical' THEN 1 ELSE 2 END")
            ->orderBy('due_date')
            ->limit($maxItems)
            ->get(['id', 'task_number', 'title', 'priority', 'due_date']);

        // 4. Today's Meetings (personal: organizer or participant)
        $meetings = Meeting::query()
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->whereDate('starts_at', '=', $today)
            ->where(function (Builder $q) use ($user): void {
                $q->where('organizer_user_id', $user->getKey())
                    ->orWhereHas('participants', fn (Builder $p) => $p->where('user_id', $user->getKey()));
            })
            ->orderBy('starts_at')
            ->limit($maxItems)
            ->get(['id', 'title', 'starts_at', 'location'])
            ->map(fn (Meeting $m): array => [
                'title' => $m->title,
                'time' => $m->starts_at?->timezone($now->getTimezone())->format('H:i') ?? '',
                'location' => $m->location,
            ])
            ->values()
            ->all();

        // 5. Role-gated essentials (strictly respects user permissions)
        $openTicketsCount = 0;
        $overdueTicketsCount = 0;
        if ($user->can('tickets.view')) {
            $closedTicketStatuses = (array) config('tickets.statuses.closed', ['closed', 'cancelled']);
            $ticketBase = Ticket::query()
                ->where('owner_user_id', $user->getKey())
                ->whereNotIn('status', $closedTicketStatuses);
            $openTicketsCount = (clone $ticketBase)->count();
            $overdueTicketsCount = (clone $ticketBase)
                ->whereNotNull('target_resolution_on')
                ->whereDate('target_resolution_on', '<', $today)
                ->count();
        }

        $crmFollowUpsCount = 0;
        if ($user->can('crm_activities.view') || $user->can('crm_leads.view')) {
            $crmFollowUpsCount = Activity::query()
                ->where(function (Builder $q) use ($user): void {
                    $q->where('assigned_to_id', $user->getKey())
                        ->orWhere(function (Builder $fallback) use ($user): void {
                            $fallback->whereNull('assigned_to_id')->where('owner_id', $user->getKey());
                        });
                })
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->whereNotNull('due_at')
                ->where('due_at', '<=', $now->endOfDay())
                ->count();
        }

        // Manager / Reviewer pending items — ONLY queues this specific user is authorized to review
        $approvals = [];
        if ($user->can('projects.review_escalations')) {
            $opsCount = $this->escalations
                ->constrainForActor(ProjectTaskEscalation::query(), $user)
                ->where('status', ProjectTaskEscalation::STATUS_SUBMITTED)
                ->count();
            if ($opsCount > 0) {
                $approvals['Ops Monitoring items'] = $opsCount;
            }
        }
        if ($user->can('leave.approve')) {
            $leaveCount = LeaveRequest::query()->where('status', LeaveRequest::PENDING)->count();
            if ($leaveCount > 0) {
                $approvals['Leave requests'] = $leaveCount;
            }
        }
        if ($user->can('finance_expenses.approve')) {
            $expCount = FinanceExpense::query()->where('status', ExpenseStatus::Submitted->value)->count();
            if ($expCount > 0) {
                $approvals['Expense claims'] = $expCount;
            }
        }
        if ($user->can('weekly_plans.approve_plan')) {
            $planCount = WeeklyPlan::query()->where('status', 'submitted')->count();
            if ($planCount > 0) {
                $approvals['Weekly plans'] = $planCount;
            }
        }

        $firstName = explode(' ', trim($user->name))[0] ?: $user->name;

        return [
            'report_date' => $today,
            'first_name' => $firstName,
            'tasks' => [
                'overdue_count' => $overdueCount,
                'overdue' => $overdueTasks->map(fn (Task $t): array => [
                    'number' => $t->task_number,
                    'title' => $t->title,
                    'days_overdue' => $t->due_date ? (int) $t->due_date->diffInDays($now) : 0,
                ])->all(),
                'due_today_count' => $dueTodayCount,
                'due_today' => $dueTodayTasks->map(fn (Task $t): array => [
                    'number' => $t->task_number,
                    'title' => $t->title,
                    'priority' => $t->priority,
                ])->all(),
                'high_in_progress_count' => $highInProgressCount,
                'high_in_progress' => $highInProgressTasks->map(fn (Task $t): array => [
                    'number' => $t->task_number,
                    'title' => $t->title,
                    'priority' => $t->priority,
                ])->all(),
            ],
            'meetings' => $meetings,
            'tickets' => [
                'open' => $openTicketsCount,
                'overdue' => $overdueTicketsCount,
            ],
            'crm_follow_ups' => $crmFollowUpsCount,
            'approvals' => $approvals,
        ];
    }

    /**
     * Format a warm, crisp Telegram HTML briefing.
     *
     * @param  array<string, mixed>  $briefing
     */
    public function formatTelegramHtml(array $briefing): string
    {
        $name = e((string) ($briefing['first_name'] ?? 'there'));
        $date = e((string) ($briefing['report_date'] ?? ''));
        $tasks = $briefing['tasks'] ?? [];

        $lines = [
            "☀️ <b>Good morning, {$name}!</b>",
            "<i>Operation ERP Briefing · {$date}</i>",
            '',
        ];

        $overdueCount = (int) ($tasks['overdue_count'] ?? 0);
        $dueTodayCount = (int) ($tasks['due_today_count'] ?? 0);
        $highCount = (int) ($tasks['high_in_progress_count'] ?? 0);

        if ($overdueCount === 0 && $dueTodayCount === 0 && $highCount === 0) {
            $lines[] = '✨ <b>Tasks:</b> All clear — no overdue or due-today tasks!';
        } else {
            if ($overdueCount > 0) {
                $lines[] = "🔴 <b>Overdue Tasks ({$overdueCount})</b>";
                foreach ($tasks['overdue'] ?? [] as $t) {
                    $lines[] = '• '.e($t['title']).' <i>('.$t['days_overdue'].'d overdue)</i>';
                }
                if ($overdueCount > count($tasks['overdue'] ?? [])) {
                    $lines[] = '<i>  + '.($overdueCount - count($tasks['overdue'])).' more overdue</i>';
                }
                $lines[] = '';
            }

            if ($dueTodayCount > 0) {
                $lines[] = "🟡 <b>Due Today ({$dueTodayCount})</b>";
                foreach ($tasks['due_today'] ?? [] as $t) {
                    $lines[] = '• '.e($t['title']);
                }
                if ($dueTodayCount > count($tasks['due_today'] ?? [])) {
                    $lines[] = '<i>  + '.($dueTodayCount - count($tasks['due_today'])).' more due today</i>';
                }
                $lines[] = '';
            }

            if ($highCount > 0) {
                $lines[] = "🔵 <b>High-Priority In Progress ({$highCount})</b>";
                foreach ($tasks['high_in_progress'] ?? [] as $t) {
                    $lines[] = '• ['.strtoupper(e((string) $t['priority'])).'] '.e($t['title']);
                }
                $lines[] = '';
            }
        }

        if (! empty($briefing['meetings'])) {
            $lines[] = '📅 <b>Today\'s Meetings</b>';
            foreach ($briefing['meetings'] as $m) {
                $time = $m['time'] !== '' ? $m['time'].' — ' : '';
                $lines[] = '• '.$time.e($m['title']);
            }
            $lines[] = '';
        }

        $extras = [];
        $openTickets = (int) ($briefing['tickets']['open'] ?? 0);
        $overdueTickets = (int) ($briefing['tickets']['overdue'] ?? 0);
        if ($openTickets > 0) {
            $extras[] = "🎫 Open tickets: <b>{$openTickets}</b>".($overdueTickets > 0 ? " ({$overdueTickets} overdue)" : '');
        }

        $crmFollowUps = (int) ($briefing['crm_follow_ups'] ?? 0);
        if ($crmFollowUps > 0) {
            $extras[] = "💼 CRM follow-ups due: <b>{$crmFollowUps}</b>";
        }

        if ($extras !== []) {
            $lines = [...$lines, ...$extras, ''];
        }

        if (! empty($briefing['approvals'])) {
            $lines[] = '✅ <b>Pending Your Review</b>';
            foreach ($briefing['approvals'] as $label => $count) {
                $lines[] = '• '.e((string) $label).": <b>{$count}</b>";
            }
            $lines[] = '';
        }

        $lines[] = 'Have a focused and productive day!';

        return trim(implode("\n", $lines));
    }

    /**
     * Format concise template parameters for Meta WhatsApp Business Cloud API.
     * Template body: "Good morning {{1}}! Today's summary: {{2}} overdue, {{3}} due today. {{4}}"
     *
     * @param  array<string, mixed>  $briefing
     * @return list<string>
     */
    public function formatWhatsAppParameters(array $briefing): array
    {
        $name = (string) ($briefing['first_name'] ?? 'Team Member');
        $tasks = $briefing['tasks'] ?? [];
        $overdue = (int) ($tasks['overdue_count'] ?? 0);
        $dueToday = (int) ($tasks['due_today_count'] ?? 0);
        $high = (int) ($tasks['high_in_progress_count'] ?? 0);

        $highlights = [];
        if ($high > 0) {
            $highlights[] = "{$high} high-priority in progress";
        }
        if (! empty($briefing['meetings'])) {
            $highlights[] = count($briefing['meetings']).' meeting(s) today';
        }
        if ((int) ($briefing['tickets']['open'] ?? 0) > 0) {
            $highlights[] = $briefing['tickets']['open'].' open ticket(s)';
        }
        if ((int) ($briefing['crm_follow_ups'] ?? 0) > 0) {
            $highlights[] = $briefing['crm_follow_ups'].' CRM follow-up(s)';
        }
        if (! empty($briefing['approvals'])) {
            $highlights[] = array_sum($briefing['approvals']).' pending review(s)';
        }

        $summary = $highlights !== []
            ? implode(', ', $highlights).'.'
            : 'All clear on urgent items — have a productive day!';

        return [$name, (string) $overdue, (string) $dueToday, $summary];
    }
}
