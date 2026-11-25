<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportQueries;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DailyOperationsReport extends Report
{
    public function key(): string
    {
        return 'daily-operations';
    }

    public function title(): string
    {
        return 'Daily operations report';
    }

    public function description(): string
    {
        return 'Monitor daily tasks, service desk activity, meetings, commitments, employee attendance, and operational performance.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function filters(): array
    {
        return ['date', 'unit', 'project', 'user', 'task_status', 'ticket_priority'];
    }

    public function defaultPreset(): string
    {
        return 'today';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $queries = $this->queries($ctx);
        $user = $ctx->user;
        $day = (string) $ctx->fromDate();
        $prevDay = CarbonImmutable::parse($day)->subDay()->toDateString();
        $dayStart = $day . ' 00:00:00';
        $dayEnd = $day . ' 23:59:59';
        $prevStart = $prevDay . ' 00:00:00';
        $prevEnd = $prevDay . ' 23:59:59';

        $r = ReportResult::make()->skipSectionCharts();

        $unitMetrics = [];
        $insights = [];
        $attentionItems = [];

        // 1. Tasks
        if ($user->can('tasks.view')) {
            $this->addTasks($r, $queries, $ctx, $day, $prevDay, $dayStart, $dayEnd, $prevStart, $prevEnd, $unitMetrics, $insights, $attentionItems);
        }

        // 2. Tickets
        if ($user->can('tickets.view')) {
            $this->addTickets($r, $queries, $ctx, $day, $prevDay, $dayStart, $dayEnd, $prevStart, $prevEnd, $unitMetrics, $insights, $attentionItems);
        }

        // 3. Meetings
        if ($user->can('meetings.view')) {
            $this->addMeetings($r, $queries, $ctx, $day, $prevDay, $dayStart, $dayEnd, $prevStart, $prevEnd, $unitMetrics, $insights, $attentionItems);
        }

        // 4. Commitments
        if ($user->can('weekly_plans.view')) {
            $this->addCommitments($r, $queries, $ctx, $day, $prevDay, $unitMetrics, $insights, $attentionItems);
        }

        // 5. Leave & Attendance (People / HR)
        if ($user->can('attendance.view') || ($user->can('reports.view_hr') && $user->can('employees.view'))) {
            $this->addWorkforce($r, $queries, $ctx, $day, $prevDay, $unitMetrics, $insights, $attentionItems);
        }

        // 6. Timesheets & Logged Hours (Operations)
        if ($user->can('timesheets.view')) {
            $this->addTimesheets($r, $queries, $ctx, $day);
        }

        // 7. Documents (Operations & Compliance)
        if ($user->can('documents.view')) {
            $this->addDocuments($r, $queries, $ctx, $day);
        }

        // 8. Department Performance Comparison Table
        $this->addDepartmentComparison($r, $unitMetrics, $user->can('organizational_units.view'));

        // 9. Operational Alerts
        if ($attentionItems !== []) {
            $r->section('Operational issues requiring attention', [
                'type' => 'Issue Type',
                'reference' => 'Reference',
                'department' => 'Department',
                'severity' => 'Priority / Severity',
                'delay' => 'Overdue / Status',
                'owner' => 'Assigned To',
            ], $attentionItems, 'Critical bottlenecks, overdue deliverables, SLA alerts, and blocked work requiring immediate management intervention.');
        }

        if (!$r->hasContent()) {
            $r->note('Your role does not include access to any module covered by this report.');
        } else {
            $r->note('Report date: ' . CarbonImmutable::parse($day)->format('l, j F Y') . ' · Previous day comparison: ' . CarbonImmutable::parse($prevDay)->format('j M Y') . '.');
            $r->note('Real-time operational dashboard scoped to your organizational units and permissions.');
        }

        return $r;
    }

    /**
     * @param  array<int, array<string, mixed>>  $unitMetrics
     * @param  list<array{observation: string, evidence: string}>  $insights
     * @param  list<array<string, mixed>>  $attentionItems
     */
    private function addTasks(
        ReportResult $r,
        ReportQueries $q,
        ReportContext $ctx,
        string $day,
        string $prevDay,
        string $dayStart,
        string $dayEnd,
        string $prevStart,
        string $prevEnd,
        array &$unitMetrics,
        array &$insights,
        array &$attentionItems,
    ): void {
        $closed = Support::taskClosed();
        $tasksQuery = $q->tasks();

        if ($ctx->taskStatus) {
            $tasksQuery->where('tasks.status', $ctx->taskStatus);
        }

        $allTasks = clone $tasksQuery;
        $openTasks = (clone $tasksQuery)->whereNotIn('tasks.status', $closed);

        // Core counts for today
        $dueTodayCount = (clone $openTasks)->where('tasks.due_date', $day)->count();
        $dueYesterdayCount = (clone $tasksQuery)->whereNotIn('tasks.status', $closed)->where('tasks.due_date', $prevDay)->count();

        $doneTodayCount = (clone $tasksQuery)->whereBetween('tasks.completed_at', [$dayStart, $dayEnd])->count();
        $doneYesterdayCount = (clone $tasksQuery)->whereBetween('tasks.completed_at', [$prevStart, $prevEnd])->count();

        $overdueCount = (clone $openTasks)->where('tasks.due_date', '<', $day)->count();
<<<<<<< HEAD
        $blockedCount = (clone $openTasks)->whereIn('tasks.status', Support::taskBlocked())->count();
        $inProgressCount = (clone $openTasks)->where('tasks.status', 'in_progress')->count();
        $pendingCount = (clone $openTasks)->whereNotIn('tasks.status', array_merge(Support::taskBlocked(), ['in_progress']))->count();
=======
        $blockedCount = (clone $openTasks)->where('tasks.status', 'blocked')->count();
        $inProgressCount = (clone $openTasks)->where('tasks.status', 'in_progress')->count();
        $pendingCount = (clone $openTasks)->whereIn('tasks.status', ['pending', 'draft', 'todo', 'backlog'])->count();
>>>>>>> beki-finance

        // On-time completion today
        $completedTodayTasks = (clone $tasksQuery)
            ->whereBetween('tasks.completed_at', [$dayStart, $dayEnd])
            ->select(['tasks.id', 'tasks.task_number', 'tasks.title', 'tasks.due_date', 'tasks.original_due_date', 'tasks.completed_at', 'tasks.assignee_user_id', 'tasks.project_id', 'tasks.organizational_unit_id'])
            ->get();

        $onTimeCount = $completedTodayTasks->filter(function ($t) use ($day) {
            $targetDue = $t->due_date ?: $t->original_due_date;

            return $targetDue === null || CarbonImmutable::parse($t->completed_at)->toDateString() <= (string) $targetDue;
        })->count();

        $completionRate = ($doneTodayCount + $dueTodayCount) > 0
            ? round(($doneTodayCount / ($doneTodayCount + $dueTodayCount)) * 100, 1)
            : ($doneTodayCount > 0 ? 100.0 : 0.0);

        // Cards: Task Performance
        $r->card('Tasks due today', $dueTodayCount, 'Open tasks with deadline on ' . $day, $dueTodayCount > 0 ? 'neutral' : 'good', $this->comparison($dueTodayCount, $dueYesterdayCount), 'Task Performance');
        $r->card('Tasks completed today', $doneTodayCount, 'Completed during ' . $day, $doneTodayCount > 0 ? 'good' : 'neutral', $this->comparison($doneTodayCount, $doneYesterdayCount), 'Task Performance');
        $r->card('Overdue tasks', $overdueCount, 'Open tasks past target deadline', $overdueCount > 0 ? 'warn' : 'good', null, 'Task Performance');
        $r->card('Blocked tasks', $blockedCount, 'Open tasks marked blocked', $blockedCount > 0 ? 'bad' : 'good', null, 'Task Performance');
        $r->card('Tasks in progress', $inProgressCount, 'Currently active tasks', 'neutral', null, 'Task Performance');
        $r->card('Pending tasks', $pendingCount, 'Backlog or pending initiation', 'neutral', null, 'Task Performance');
        $r->card('Task completion rate', $completionRate . '%', $doneTodayCount . ' of ' . ($doneTodayCount + $dueTodayCount) . ' due/closed work', $completionRate >= 80 ? 'good' : ($completionRate < 50 ? 'warn' : 'neutral'), null, 'Task Performance');
        $r->card('Completed on time', $doneTodayCount > 0 ? Support::pct($onTimeCount, $doneTodayCount) : '—', $onTimeCount . ' of ' . $doneTodayCount . ' completed without delay', $onTimeCount === $doneTodayCount && $doneTodayCount > 0 ? 'good' : ($onTimeCount < $doneTodayCount ? 'warn' : 'neutral'), null, 'Task Performance');

        // Charts: Daily Task Status Distribution (Donut)
        $r->chart('Daily task status distribution', [
            ['key' => 'completed', 'label' => 'Completed Today', 'value' => $doneTodayCount],
            ['key' => 'in_progress', 'label' => 'In Progress', 'value' => $inProgressCount],
            ['key' => 'pending', 'label' => 'Pending / Backlog', 'value' => $pendingCount],
            ['key' => 'overdue', 'label' => 'Overdue', 'value' => $overdueCount],
            ['key' => 'blocked', 'label' => 'Blocked', 'value' => $blockedCount],
        ], 'donut');

        // Charts: Task Completion Performance (Column)
        $r->chart('Task completion performance', [
            ['key' => 'due', 'label' => 'Due Today', 'value' => $dueTodayCount],
            ['key' => 'done', 'label' => 'Done Today', 'value' => $doneTodayCount],
            ['key' => 'overdue', 'label' => 'Overdue Backlog', 'value' => $overdueCount],
            ['key' => 'blocked', 'label' => 'Blocked Work', 'value' => $blockedCount],
        ], 'column');

        // Build Table 5.A: Tasks Due Today
        $dueTodayList = (clone $openTasks)
            ->where('tasks.due_date', $day)
            ->leftJoin('projects', 'projects.id', '=', 'tasks.project_id')
            ->select([
                'tasks.id',
                'tasks.task_number',
                'tasks.title',
                'tasks.status',
                'tasks.priority',
                'tasks.due_date',
                'tasks.assignee_user_id',
                'tasks.organizational_unit_id',
                'projects.project_number',
                'projects.name as project_name',
            ])
            ->orderBy('tasks.priority', 'desc')
            ->limit($ctx->limit)
            ->get();

        $assigneeNames = Support::userNames($dueTodayList->pluck('assignee_user_id'));
        $unitNames = Support::unitNames($dueTodayList->pluck('organizational_unit_id'));

        $r->section('Tasks due on this day', [
            'number' => 'Task Number',
            'title' => 'Task Title',
            'project' => 'Project',
            'assignee' => 'Assigned Employee',
            'department' => 'Department',
            'status' => 'Status',
            'priority' => 'Priority',
            'due' => 'Due Date',
            'completion' => 'Completion Status',
        ], $dueTodayList->map(fn($t) => [
                'number' => Support::link((string) $t->task_number, '/tasks/' . $t->id),
                'title' => $t->title,
                'project' => $t->project_number ? $t->project_number . ' · ' . $t->project_name : '—',
                'assignee' => $t->assignee_user_id ? ($assigneeNames[(int) $t->assignee_user_id] ?? '—') : 'Unassigned',
                'department' => $unitNames[(int) $t->organizational_unit_id] ?? '—',
                'status' => Support::statusLabel('task', $t->status),
                'priority' => Support::humanize($t->priority),
                'due' => Support::date($t->due_date),
                'completion' => 'Pending (Due Today)',
            ])->all(), 'Open tasks scheduled with a delivery deadline on ' . $day . '.');

        // Build Table 5.B: Tasks Completed Today
        $completedTodayDetails = (clone $tasksQuery)
            ->whereBetween('tasks.completed_at', [$dayStart, $dayEnd])
            ->leftJoin('projects', 'projects.id', '=', 'tasks.project_id')
            ->select([
                'tasks.id',
                'tasks.task_number',
                'tasks.title',
                'tasks.status',
                'tasks.priority',
                'tasks.due_date',
                'tasks.original_due_date',
                'tasks.completed_at',
                'tasks.assignee_user_id',
                'tasks.organizational_unit_id',
                'projects.project_number',
                'projects.name as project_name',
            ])
            ->orderByDesc('tasks.completed_at')
            ->limit($ctx->limit)
            ->get();

        $compAssigneeNames = Support::userNames($completedTodayDetails->pluck('assignee_user_id'));
        $compUnitNames = Support::unitNames($completedTodayDetails->pluck('organizational_unit_id'));

        $r->section('Tasks completed on this day', [
            'number' => 'Task Number',
            'title' => 'Task Title',
            'project' => 'Project',
            'assignee' => 'Assigned Employee',
            'department' => 'Department',
            'completed_at' => 'Completed At',
            'due' => 'Original Due Date',
            'timeliness' => 'On-Time / Late',
        ], $completedTodayDetails->map(function ($t) use ($compAssigneeNames, $compUnitNames) {
            $targetDue = $t->due_date ?: $t->original_due_date;
            $isOnTime = $targetDue === null || CarbonImmutable::parse($t->completed_at)->toDateString() <= (string) $targetDue;
            $delayDays = $targetDue !== null ? Support::days((string) $targetDue, CarbonImmutable::parse($t->completed_at)->toDateString()) : 0;

            return [
                'number' => Support::link((string) $t->task_number, '/tasks/' . $t->id),
                'title' => $t->title,
                'project' => $t->project_number ? $t->project_number . ' · ' . $t->project_name : '—',
                'assignee' => $t->assignee_user_id ? ($compAssigneeNames[(int) $t->assignee_user_id] ?? '—') : 'Unassigned',
                'department' => $compUnitNames[(int) $t->organizational_unit_id] ?? '—',
                'completed_at' => Support::time($t->completed_at) . ' · ' . Support::date($t->completed_at),
                'due' => $targetDue ? Support::date($targetDue) : '—',
                'timeliness' => $isOnTime ? 'On Time' : 'Late (+' . $delayDays . 'd)',
            ];
        })->all(), 'Tasks marked finished or completed during ' . $day . '.');

        // Build Table 5.C: Overdue Tasks
        $overdueList = (clone $openTasks)
            ->where('tasks.due_date', '<', $day)
            ->leftJoin('projects', 'projects.id', '=', 'tasks.project_id')
            ->select([
                'tasks.id',
                'tasks.task_number',
                'tasks.title',
                'tasks.status',
                'tasks.priority',
                'tasks.due_date',
                'tasks.assignee_user_id',
                'tasks.organizational_unit_id',
                'projects.project_number',
                'projects.name as project_name',
            ])
            ->orderBy('tasks.due_date')
            ->limit($ctx->limit)
            ->get();

        $overdueAssignees = Support::userNames($overdueList->pluck('assignee_user_id'));
        $overdueUnits = Support::unitNames($overdueList->pluck('organizational_unit_id'));

        $r->section('Overdue tasks', [
            'number' => 'Task Number',
            'title' => 'Task Title',
            'project' => 'Project',
            'assignee' => 'Assigned Employee',
            'department' => 'Department',
            'status' => 'Status',
            'priority' => 'Priority',
            'due' => 'Due Date',
            'days_overdue' => 'Days Overdue',
        ], $overdueList->map(function ($t) use ($day, $overdueAssignees, $overdueUnits) {
            $daysLate = max(1, (int) Support::days($t->due_date, $day));

            return [
                'number' => Support::link((string) $t->task_number, '/tasks/' . $t->id),
                'title' => $t->title,
                'project' => $t->project_number ? $t->project_number . ' · ' . $t->project_name : '—',
                'assignee' => $t->assignee_user_id ? ($overdueAssignees[(int) $t->assignee_user_id] ?? '—') : 'Unassigned',
                'department' => $overdueUnits[(int) $t->organizational_unit_id] ?? '—',
                'status' => Support::statusLabel('task', $t->status),
                'priority' => Support::humanize($t->priority),
                'due' => Support::date($t->due_date),
                'days_overdue' => $daysLate . ' days',
            ];
        })->all(), 'Open tasks whose target completion date expired before ' . $day . '.');

        // Collect Attention Items for Tasks (High-priority overdue or blocked)
        foreach ($overdueList->take(20) as $t) {
            $daysLate = max(1, (int) Support::days($t->due_date, $day));
            if ($t->priority === 'urgent' || $t->priority === 'high' || $daysLate >= 3) {
                $attentionItems[] = [
                    'type' => 'Overdue Task',
                    'reference' => Support::link($t->task_number . ' · ' . $t->title, '/tasks/' . $t->id),
                    'department' => $overdueUnits[(int) $t->organizational_unit_id] ?? '—',
                    'severity' => Support::humanize($t->priority),
                    'delay' => $daysLate . 'd overdue',
                    'owner' => $t->assignee_user_id ? ($overdueAssignees[(int) $t->assignee_user_id] ?? '—') : 'Unassigned',
                ];
            }
        }

<<<<<<< HEAD
        $blockedList = (clone $openTasks)->whereIn('tasks.status', Support::taskBlocked())->limit(10)->get();
=======
        $blockedList = (clone $openTasks)->where('tasks.status', 'blocked')->limit(10)->get();
>>>>>>> beki-finance
        $blockedAssignees = Support::userNames($blockedList->pluck('assignee_user_id'));
        $blockedUnits = Support::unitNames($blockedList->pluck('organizational_unit_id'));
        foreach ($blockedList as $t) {
            $attentionItems[] = [
                'type' => 'Blocked Task',
                'reference' => Support::link($t->task_number . ' · ' . $t->title, '/tasks/' . $t->id),
                'department' => $blockedUnits[(int) $t->organizational_unit_id] ?? '—',
                'severity' => Support::humanize($t->priority),
                'delay' => 'Execution Blocked',
                'owner' => $t->assignee_user_id ? ($blockedAssignees[(int) $t->assignee_user_id] ?? '—') : 'Unassigned',
            ];
        }

        // Aggregate unit metrics for tasks
        $unitDueGroup = (clone $openTasks)->where('tasks.due_date', $day)->selectRaw('tasks.organizational_unit_id as uid, count(*) as c')->groupBy('tasks.organizational_unit_id')->pluck('c', 'uid')->all();
        $unitDoneGroup = (clone $tasksQuery)->whereBetween('tasks.completed_at', [$dayStart, $dayEnd])->selectRaw('tasks.organizational_unit_id as uid, count(*) as c')->groupBy('tasks.organizational_unit_id')->pluck('c', 'uid')->all();
        $unitOverdueGroup = (clone $openTasks)->where('tasks.due_date', '<', $day)->selectRaw('tasks.organizational_unit_id as uid, count(*) as c')->groupBy('tasks.organizational_unit_id')->pluck('c', 'uid')->all();
<<<<<<< HEAD
        $unitBlockedGroup = (clone $openTasks)->whereIn('tasks.status', Support::taskBlocked())->selectRaw('tasks.organizational_unit_id as uid, count(*) as c')->groupBy('tasks.organizational_unit_id')->pluck('c', 'uid')->all();
=======
        $unitBlockedGroup = (clone $openTasks)->where('tasks.status', 'blocked')->selectRaw('tasks.organizational_unit_id as uid, count(*) as c')->groupBy('tasks.organizational_unit_id')->pluck('c', 'uid')->all();
>>>>>>> beki-finance

        $allUnitIds = array_unique([...array_keys($unitDueGroup), ...array_keys($unitDoneGroup), ...array_keys($unitOverdueGroup), ...array_keys($unitBlockedGroup)]);
        foreach ($allUnitIds as $uid) {
            $u = (int) $uid;
            if ($u <= 0) {
                continue;
            }
            $unitMetrics[$u] ??= [];
            $unitMetrics[$u]['tasks_due'] = (int) ($unitDueGroup[$u] ?? 0);
            $unitMetrics[$u]['tasks_completed'] = (int) ($unitDoneGroup[$u] ?? 0);
            $unitMetrics[$u]['tasks_overdue'] = (int) ($unitOverdueGroup[$u] ?? 0);
            $unitMetrics[$u]['tasks_blocked'] = (int) ($unitBlockedGroup[$u] ?? 0);
        }

        // Insights for tasks
        if ($doneTodayCount > 0) {
            $insights[] = [
                'observation' => 'Task Execution Velocity',
                'evidence' => $doneTodayCount . ' task(s) completed on ' . $day . ' (' . $onTimeCount . ' on-time). Daily completion rate is ' . $completionRate . '%.',
            ];
        }

        if ($overdueCount > 0) {
            $worstOverdue = $overdueList->first();
            $worstDays = $worstOverdue ? max(1, (int) Support::days($worstOverdue->due_date, $day)) : 0;
            $insights[] = [
                'observation' => 'Overdue Task Concentration',
                'evidence' => $overdueCount . ' task(s) in the active pipeline are overdue. Longest delay: ' . $worstDays . ' days on Task ' . $worstOverdue?->task_number . '.',
            ];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $unitMetrics
     * @param  list<array{observation: string, evidence: string}>  $insights
     * @param  list<array<string, mixed>>  $attentionItems
     */
    private function addTickets(
        ReportResult $r,
        ReportQueries $q,
        ReportContext $ctx,
        string $day,
        string $prevDay,
        string $dayStart,
        string $dayEnd,
        string $prevStart,
        string $prevEnd,
        array &$unitMetrics,
        array &$insights,
        array &$attentionItems,
    ): void {
        $closed = Support::ticketClosed();
        $ticketsQuery = $q->tickets();

        if ($ctx->ticketPriority) {
            $ticketsQuery->where('tickets.priority', $ctx->ticketPriority);
        }

        $allTickets = clone $ticketsQuery;
        $openTickets = (clone $ticketsQuery)->whereNotIn('tickets.status', $closed);

        // Ticket counts
        $receivedToday = (clone $ticketsQuery)->where('tickets.reported_on', $day)->count();
        $receivedYesterday = (clone $ticketsQuery)->where('tickets.reported_on', $prevDay)->count();

        $resolvedToday = (clone $ticketsQuery)->whereBetween('tickets.resolved_at', [$dayStart, $dayEnd])->count();
        $resolvedYesterday = (clone $ticketsQuery)->whereBetween('tickets.resolved_at', [$prevStart, $prevEnd])->count();

        $openCount = (clone $openTickets)->count();

        $highPriorityCount = (clone $openTickets)
            ->where(fn($w) => $w->whereIn('tickets.priority', ['high', 'urgent', 'critical'])->orWhereIn('tickets.severity', ['high', 'critical']))
            ->count();

        $criticalCount = (clone $openTickets)
            ->where(fn($w) => $w->where('tickets.priority', 'critical')->orWhere('tickets.severity', 'critical'))
            ->count();

        $nearSlaCount = (clone $openTickets)
            ->where(fn($w) => $w->where('tickets.sla_status', 'warning')
                ->orWhereNotNull('tickets.sla_warning_at')
                ->orWhereRaw('tickets.resolution_due_at IS NOT NULL AND tickets.resolution_due_at >= ? AND tickets.resolution_due_at <= ?', [now(), now()->addHours(24)]))
            ->count();

        $slaBreachesToday = (clone $ticketsQuery)
            ->where('tickets.sla_breached', true)
            ->where(fn($w) => $w->whereBetween('tickets.sla_breached_at', [$dayStart, $dayEnd])->orWhere('tickets.reported_on', $day))
            ->count();

        // Average response & resolution times
        $respondedRows = (clone $ticketsQuery)
            ->where('tickets.reported_on', $day)
            ->whereNotNull('tickets.first_responded_at')
            ->select(['tickets.created_at', 'tickets.first_responded_at'])
            ->get();
        $avgResponseHours = $respondedRows->isNotEmpty()
            ? round($respondedRows->average(fn($t) => CarbonImmutable::parse($t->created_at)->diffInMinutes(CarbonImmutable::parse($t->first_responded_at))) / 60, 1)
            : null;

        $resolvedRows = (clone $ticketsQuery)
            ->whereBetween('tickets.resolved_at', [$dayStart, $dayEnd])
            ->select(['tickets.created_at', 'tickets.resolved_at'])
            ->get();
        $avgResolutionHours = $resolvedRows->isNotEmpty()
            ? round($resolvedRows->average(fn($t) => CarbonImmutable::parse($t->created_at)->diffInMinutes(CarbonImmutable::parse($t->resolved_at))) / 60, 1)
            : null;

        // Cards: Ticket & Service Desk Performance
        $r->card('Tickets received today', $receivedToday, 'Reported during ' . $day, 'neutral', $this->comparison($receivedToday, $receivedYesterday), 'Ticket & Service Desk Performance');
        $r->card('Tickets resolved today', $resolvedToday, 'Resolved during ' . $day, $resolvedToday > 0 ? 'good' : 'neutral', $this->comparison($resolvedToday, $resolvedYesterday), 'Ticket & Service Desk Performance');
        $r->card('Currently open tickets', $openCount, 'Active open ticket backlog', $openCount > 20 ? 'warn' : 'neutral', null, 'Ticket & Service Desk Performance');
        $r->card('Open high-priority tickets', $highPriorityCount, 'High, urgent or critical priority', $highPriorityCount > 0 ? 'bad' : 'good', null, 'Ticket & Service Desk Performance');
        $r->card('Critical tickets', $criticalCount, 'System critical severity/priority', $criticalCount > 0 ? 'bad' : 'good', null, 'Ticket & Service Desk Performance');
        $r->card('Tickets near SLA deadline', $nearSlaCount, 'Approaching target resolution deadline', $nearSlaCount > 0 ? 'warn' : 'good', null, 'Ticket & Service Desk Performance');
        $r->card('SLA breaches today', $slaBreachesToday, 'Tickets exceeding SLA thresholds', $slaBreachesToday > 0 ? 'bad' : 'good', null, 'Ticket & Service Desk Performance');
        $r->card('Avg first response time', $avgResponseHours !== null ? $avgResponseHours . ' hrs' : '—', 'From creation to first agent response', 'neutral', null, 'Ticket & Service Desk Performance');
        $r->card('Avg resolution time', $avgResolutionHours !== null ? $avgResolutionHours . ' hrs' : '—', 'From creation to resolution', 'neutral', null, 'Ticket & Service Desk Performance');

        // Charts: Ticket Status Distribution (Donut)
        $statusCounts = (clone $ticketsQuery)->selectRaw('tickets.status as st, count(*) as c')->groupBy('tickets.status')->pluck('c', 'st')->all();
        $ticketStatusPoints = [];
        foreach ($statusCounts as $st => $cnt) {
            $ticketStatusPoints[] = [
                'key' => (string) $st,
                'label' => Support::statusLabel('ticket', (string) $st),
                'value' => (int) $cnt,
            ];
        }
        if ($ticketStatusPoints !== []) {
            $r->chart('Ticket status distribution', $ticketStatusPoints, 'donut');
        }

        // Charts: 7-Day Inbound vs Resolved Trend (Grouped)
        $trendGroups = [];
        $dayCarbon = CarbonImmutable::parse($day);
        for ($i = 6; $i >= 0; $i--) {
            $tDate = $dayCarbon->subDays($i)->toDateString();
            $tLabel = $dayCarbon->subDays($i)->format('D j M');
            $tStart = $tDate . ' 00:00:00';
            $tEnd = $tDate . ' 23:59:59';

            $tOpened = (clone $allTickets)->where('tickets.reported_on', $tDate)->count();
            $tResolved = (clone $allTickets)->whereBetween('tickets.resolved_at', [$tStart, $tEnd])->count();

            $trendGroups[] = [
                'key' => $tDate,
                'label' => $tLabel,
                'planned' => $tOpened,
                'delivered' => $tResolved,
            ];
        }
        $r->groupedChart('Ticket 7-day flow: Opened vs Resolved', $trendGroups, ['Opened', 'Resolved']);

        // Table 5.D: Tickets Reported Today
        $reportedTodayList = (clone $ticketsQuery)
            ->where('tickets.reported_on', $day)
            ->leftJoin('ticket_categories', 'ticket_categories.id', '=', 'tickets.ticket_category_id')
            ->leftJoin('projects', 'projects.id', '=', 'tickets.project_id')
            ->select([
                'tickets.id',
                'tickets.ticket_number',
                'tickets.title',
                'tickets.workflow_area',
                'tickets.status',
                'tickets.priority',
                'tickets.severity',
                'tickets.reported_on',
                'tickets.target_resolution_on',
                'tickets.owner_user_id',
                'tickets.organizational_unit_id',
                'ticket_categories.name as category_name',
                'projects.project_number',
                'projects.name as project_name',
            ])
            ->orderBy('tickets.priority', 'desc')
            ->limit($ctx->limit)
            ->get();

        $ticketOwners = Support::userNames($reportedTodayList->pluck('owner_user_id'));

        $r->section('Tickets reported on this day', [
            'number' => 'Ticket Number',
            'title' => 'Title',
            'category' => 'Ticket Category',
            'workflow_area' => 'Workflow Area',
            'project' => 'Project',
            'owner' => 'Owner / Assignee',
            'status' => 'Status',
            'priority' => 'Priority',
            'reported_on' => 'Reported Date',
            'sla_target' => 'SLA Target',
        ], $reportedTodayList->map(fn($t) => [
                'number' => Support::link((string) $t->ticket_number, '/tickets/' . $t->id),
                'title' => $t->title,
                'category' => $t->category_name ?: 'General',
                'workflow_area' => Support::humanize($t->workflow_area),
                'project' => $t->project_number ? $t->project_number . ' · ' . $t->project_name : '—',
                'owner' => $t->owner_user_id ? ($ticketOwners[(int) $t->owner_user_id] ?? '—') : 'Unassigned',
                'status' => Support::statusLabel('ticket', $t->status),
                'priority' => Support::humanize($t->priority),
                'reported_on' => Support::date($t->reported_on),
                'sla_target' => $t->target_resolution_on ? Support::date($t->target_resolution_on) : 'Standard',
            ])->all(), 'Inbound support requests, incidents and service desk tickets opened on ' . $day . '.');

        // Table 5.E: Open High-Priority Tickets
        $highPriorityList = (clone $openTickets)
            ->where(fn($w) => $w->whereIn('tickets.priority', ['high', 'urgent', 'critical'])->orWhereIn('tickets.severity', ['high', 'critical']))
            ->leftJoin('ticket_categories', 'ticket_categories.id', '=', 'tickets.ticket_category_id')
            ->leftJoin('projects', 'projects.id', '=', 'tickets.project_id')
            ->select([
                'tickets.id',
                'tickets.ticket_number',
                'tickets.title',
                'tickets.status',
                'tickets.priority',
                'tickets.severity',
                'tickets.reported_on',
                'tickets.resolution_due_at',
                'tickets.target_resolution_on',
                'tickets.owner_user_id',
                'tickets.organizational_unit_id',
                'ticket_categories.name as category_name',
                'projects.project_number',
                'projects.name as project_name',
            ])
            ->orderBy('tickets.reported_on')
            ->limit($ctx->limit)
            ->get();

        $highOwners = Support::userNames($highPriorityList->pluck('owner_user_id'));
        $highUnits = Support::unitNames($highPriorityList->pluck('organizational_unit_id'));

        $r->section('Open high-priority tickets', [
            'number' => 'Ticket Number',
            'title' => 'Title',
            'category' => 'Category',
            'project' => 'Project',
            'owner' => 'Owner',
            'status' => 'Status',
            'priority' => 'Priority',
            'reported_on' => 'Reported Date',
            'sla_deadline' => 'SLA Deadline',
            'age' => 'Age in Days',
        ], $highPriorityList->map(function ($t) use ($day, $highOwners) {
            $ageDays = max(0, (int) Support::days($t->reported_on, $day));
            $deadline = $t->resolution_due_at ? Support::date($t->resolution_due_at) : ($t->target_resolution_on ? Support::date($t->target_resolution_on) : '—');

            return [
                'number' => Support::link((string) $t->ticket_number, '/tickets/' . $t->id),
                'title' => $t->title,
                'category' => $t->category_name ?: 'General',
                'project' => $t->project_number ? $t->project_number . ' · ' . $t->project_name : '—',
                'owner' => $t->owner_user_id ? ($highOwners[(int) $t->owner_user_id] ?? '—') : 'Unassigned',
                'status' => Support::statusLabel('ticket', $t->status),
                'priority' => Support::humanize($t->priority),
                'reported_on' => Support::date($t->reported_on),
                'sla_deadline' => $deadline,
                'age' => $ageDays . 'd',
            ];
        })->all(), 'Unresolved tickets with high or critical priority requiring immediate resolution.');

        // Table 6.A: Ticket SLA Monitoring & Compliance
        $slaAuditList = (clone $openTickets)
            ->leftJoin('ticket_categories', 'ticket_categories.id', '=', 'tickets.ticket_category_id')
            ->select([
                'tickets.id',
                'tickets.ticket_number',
                'tickets.title',
                'tickets.sla_status',
                'tickets.sla_breached',
                'tickets.first_responded_at',
                'tickets.first_response_due_at',
                'tickets.resolution_due_at',
                'tickets.sla_paused_seconds',
                'ticket_categories.name as category_name',
            ])
            ->where(fn($w) => $w->whereNotNull('tickets.resolution_due_at')->orWhere('tickets.sla_breached', true)->orWhere('tickets.sla_status', 'warning'))
            ->orderBy('tickets.sla_breached', 'desc')
            ->limit($ctx->limit)
            ->get();

        $r->section('Ticket SLA monitoring & compliance', [
            'number' => 'Ticket',
            'title' => 'Title',
            'category' => 'Category',
            'first_response_sla' => 'First Response SLA',
            'resolution_sla' => 'Resolution SLA',
            'sla_status' => 'SLA Status',
            'breached' => 'SLA Breached',
            'paused_time' => 'Paused Time',
        ], $slaAuditList->map(function ($t) {
            $respStatus = $t->first_responded_at ? 'Met (' . Support::time($t->first_responded_at) . ')' : ($t->first_response_due_at ? 'Target: ' . Support::time($t->first_response_due_at) : 'Pending');
            $resStatus = $t->resolution_due_at ? Support::date($t->resolution_due_at) : 'Active';
            $pausedMin = $t->sla_paused_seconds > 0 ? round($t->sla_paused_seconds / 60) . ' min' : '0 min';

            return [
                'number' => Support::link((string) $t->ticket_number, '/tickets/' . $t->id),
                'title' => $t->title,
                'category' => $t->category_name ?: 'General',
                'first_response_sla' => $respStatus,
                'resolution_sla' => $resStatus,
                'sla_status' => Support::humanize($t->sla_status ?: 'within_sla'),
                'breached' => $t->sla_breached ? 'YES (Breached)' : 'No',
                'paused_time' => $pausedMin,
            ];
        })->all(), 'SLA conformance, pause durations, and breach alerts.');

        // Table 6.B: Ticket Aging & Blockers
        $agingList = (clone $openTickets)
            ->leftJoin('tasks', 'tasks.id', '=', 'tickets.task_id')
            ->select([
                'tickets.id',
                'tickets.ticket_number',
                'tickets.title',
                'tickets.status',
                'tickets.priority',
                'tickets.reported_on',
                'tickets.sla_status',
                'tasks.id as task_id',
                'tasks.task_number',
                'tasks.title as task_title',
            ])
            ->where(fn($w) => $w->where('tickets.reported_on', '<=', CarbonImmutable::parse($day)->subDays(7)->toDateString())
                ->orWhereNotNull('tickets.task_id'))
            ->orderBy('tickets.reported_on')
            ->limit($ctx->limit)
            ->get();

        $r->section('Ticket aging, blockers & task dependencies', [
            'number' => 'Ticket',
            'title' => 'Title',
            'status' => 'Status',
            'priority' => 'Priority',
            'age_days' => 'Age (Days)',
            'linked_task' => 'Linked Task Dependency',
            'sla_status' => 'SLA Status',
        ], $agingList->map(function ($t) use ($day) {
            $ageDays = max(0, (int) Support::days($t->reported_on, $day));
            $linked = $t->task_id ? Support::link($t->task_number . ' · ' . $t->task_title, '/tasks/' . $t->task_id) : '—';

            return [
                'number' => Support::link((string) $t->ticket_number, '/tickets/' . $t->id),
                'title' => $t->title,
                'status' => Support::statusLabel('ticket', $t->status),
                'priority' => Support::humanize($t->priority),
                'age_days' => $ageDays . ' days',
                'linked_task' => $linked,
                'sla_status' => Support::humanize($t->sla_status ?: 'within_sla'),
            ];
        })->all(), 'Tickets aged past 7 days and issues blocking development tasks.');

        // Collect Attention Items for Tickets
        foreach ($highPriorityList->take(15) as $t) {
            if ($t->priority === 'critical' || $t->severity === 'critical') {
                $attentionItems[] = [
                    'type' => 'Critical Ticket',
                    'reference' => Support::link($t->ticket_number . ' · ' . $t->title, '/tickets/' . $t->id),
                    'department' => $highUnits[(int) $t->organizational_unit_id] ?? '—',
                    'severity' => 'Critical',
                    'delay' => max(0, (int) Support::days($t->reported_on, $day)) . 'd Open',
                    'owner' => $t->owner_user_id ? ($highOwners[(int) $t->owner_user_id] ?? '—') : 'Unassigned',
                ];
            }
        }

        $breachedList = (clone $openTickets)->where('tickets.sla_breached', true)->limit(10)->get();
        $breachedOwners = Support::userNames($breachedList->pluck('owner_user_id'));
        $breachedUnits = Support::unitNames($breachedList->pluck('organizational_unit_id'));
        foreach ($breachedList as $t) {
            $attentionItems[] = [
                'type' => 'SLA Breached Ticket',
                'reference' => Support::link($t->ticket_number . ' · ' . $t->title, '/tickets/' . $t->id),
                'department' => $breachedUnits[(int) $t->organizational_unit_id] ?? '—',
                'severity' => Support::humanize($t->priority),
                'delay' => 'SLA Target Exceeded',
                'owner' => $t->owner_user_id ? ($breachedOwners[(int) $t->owner_user_id] ?? '—') : 'Unassigned',
            ];
        }

        // Aggregate unit metrics for tickets
        $unitOpenTickets = (clone $openTickets)->selectRaw('tickets.organizational_unit_id as uid, count(*) as c')->groupBy('tickets.organizational_unit_id')->pluck('c', 'uid')->all();
        $unitHighTickets = (clone $openTickets)->where(fn($w) => $w->whereIn('tickets.priority', ['high', 'urgent', 'critical'])->orWhereIn('tickets.severity', ['high', 'critical']))->selectRaw('tickets.organizational_unit_id as uid, count(*) as c')->groupBy('tickets.organizational_unit_id')->pluck('c', 'uid')->all();

        foreach (array_unique([...array_keys($unitOpenTickets), ...array_keys($unitHighTickets)]) as $uid) {
            $u = (int) $uid;
            if ($u <= 0) {
                continue;
            }
            $unitMetrics[$u] ??= [];
            $unitMetrics[$u]['open_tickets'] = (int) ($unitOpenTickets[$u] ?? 0);
            $unitMetrics[$u]['high_tickets'] = (int) ($unitHighTickets[$u] ?? 0);
        }

        // Insights for tickets
        $insights[] = [
            'observation' => 'Service Desk Daily Balance',
            'evidence' => $receivedToday . ' ticket(s) received vs. ' . $resolvedToday . ' resolved on ' . $day . '. Open queue backlog stands at ' . $openCount . ' (' . $highPriorityCount . ' high/critical).',
        ];

        if ($slaBreachesToday > 0) {
            $insights[] = [
                'observation' => 'SLA Compliance Alert',
                'evidence' => $slaBreachesToday . ' ticket(s) breached SLA deadlines today. Urgent triage is required to restore SLA posture.',
            ];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $unitMetrics
     * @param  list<array{observation: string, evidence: string}>  $insights
     * @param  list<array<string, mixed>>  $attentionItems
     */
    private function addMeetings(
        ReportResult $r,
        ReportQueries $q,
        ReportContext $ctx,
        string $day,
        string $prevDay,
        string $dayStart,
        string $dayEnd,
        string $prevStart,
        string $prevEnd,
        array &$unitMetrics,
        array &$insights,
        array &$attentionItems,
    ): void {
        $meetingsQuery = $q->meetings();
        $scheduledToday = (clone $meetingsQuery)->whereBetween('meetings.starts_at', [$dayStart, $dayEnd])->count();
        $scheduledYesterday = (clone $meetingsQuery)->whereBetween('meetings.starts_at', [$prevStart, $prevEnd])->count();
        $completedToday = (clone $meetingsQuery)->whereBetween('meetings.starts_at', [$dayStart, $dayEnd])->where('meetings.status', 'completed')->count();

        $r->card('Meetings scheduled today', $scheduledToday, 'Operational sessions on ' . $day, 'neutral', $this->comparison($scheduledToday, $scheduledYesterday), 'Meetings & Weekly Commitments');
        $r->card('Meetings completed today', $completedToday, 'Concluded sessions', $completedToday > 0 ? 'good' : 'neutral', null, 'Meetings & Weekly Commitments');

        // Meetings table
        $meetingsList = (clone $meetingsQuery)
            ->whereBetween('meetings.starts_at', [$dayStart, $dayEnd])
            ->select([
                'meetings.id',
                'meetings.meeting_number',
                'meetings.title',
                'meetings.starts_at',
                'meetings.ends_at',
                'meetings.location',
                'meetings.status',
                'meetings.organizer_user_id',
                'meetings.organizational_unit_id',
            ])
            ->orderBy('meetings.starts_at')
            ->limit($ctx->limit)
            ->get();

        $meetingIds = $meetingsList->pluck('id')->map(fn($id) => (int) $id)->all();
        $organizerNames = Support::userNames($meetingsList->pluck('organizer_user_id'));

        $participantCounts = DB::table('meeting_participants')
            ->whereIn('meeting_id', $meetingIds)
            ->selectRaw('meeting_id, count(*) as c')
            ->groupBy('meeting_id')
            ->pluck('c', 'meeting_id')
            ->all();

        $actionCounts = DB::table('meeting_action_items')
            ->whereIn('meeting_id', $meetingIds)
            ->selectRaw('meeting_id, count(*) as c')
            ->groupBy('meeting_id')
            ->pluck('c', 'meeting_id')
            ->all();

        $r->section('Meetings scheduled on this day', [
            'title' => 'Meeting Title',
            'organizer' => 'Organizer',
            'date' => 'Date',
            'time' => 'Start & End Time',
            'location' => 'Location',
            'participants' => 'Participants',
            'status' => 'Status',
            'action_items' => 'Action Items',
        ], $meetingsList->map(function ($m) use ($organizerNames, $participantCounts, $actionCounts) {
            $mId = (int) $m->id;
            $timeStr = Support::time($m->starts_at) . ($m->ends_at ? ' – ' . Support::time($m->ends_at) : '');

            return [
                'title' => Support::link($m->meeting_number . ' · ' . $m->title, '/meetings/' . $m->id),
                'organizer' => $organizerNames[(int) $m->organizer_user_id] ?? '—',
                'date' => Support::date($m->starts_at),
                'time' => $timeStr,
                'location' => $m->location ?: 'Online / TBD',
                'participants' => (int) ($participantCounts[$mId] ?? 0) . ' attendees',
                'status' => Support::statusLabel('meeting', $m->status),
                'action_items' => (int) ($actionCounts[$mId] ?? 0) . ' items',
            ];
        })->all(), 'Scheduled team alignments, reviews, and client check-ins on ' . $day . '.');

        // Department roll-up for meetings
        $unitMeetings = $meetingsList->groupBy('organizational_unit_id');
        foreach ($unitMeetings as $uid => $mList) {
            $u = (int) $uid;
            if ($u <= 0) {
                continue;
            }
            $unitMetrics[$u] ??= [];
            $unitMetrics[$u]['meetings'] = $mList->count();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $unitMetrics
     * @param  list<array{observation: string, evidence: string}>  $insights
     * @param  list<array<string, mixed>>  $attentionItems
     */
    private function addCommitments(
        ReportResult $r,
        ReportQueries $q,
        ReportContext $ctx,
        string $day,
        string $prevDay,
        array &$unitMetrics,
        array &$insights,
        array &$attentionItems,
    ): void {
        $deliveredStatuses = Support::commitmentDelivered();
        $missedStatuses = Support::commitmentMissed();
        $carriedStatuses = Support::commitmentCarried();

        $commitmentsQuery = $q->commitments()->where('weekly_commitments.due_date', $day);

        $dueCount = (clone $commitmentsQuery)->count();
        $deliveredCount = (clone $commitmentsQuery)->whereIn('weekly_commitments.status', $deliveredStatuses)->count();
        $missedCount = (clone $commitmentsQuery)->whereIn('weekly_commitments.status', $missedStatuses)->count();
        $carriedCount = (clone $commitmentsQuery)->whereIn('weekly_commitments.status', $carriedStatuses)->count();

        $deliveryRate = $dueCount > 0 ? round(($deliveredCount / $dueCount) * 100, 1) : 0.0;

        $r->card('Commitments due today', $dueCount, 'Sprint commitments due on ' . $day, 'neutral', null, 'Meetings & Weekly Commitments');
        $r->card('Commitments delivered', $deliveredCount, 'Completed or approved', $deliveredCount > 0 ? 'good' : 'neutral', null, 'Meetings & Weekly Commitments');
        $r->card('Missed commitments', $missedCount, 'Commitments marked missed/failed', $missedCount > 0 ? 'bad' : 'good', null, 'Meetings & Weekly Commitments');
        $r->card('Carried-over commitments', $carriedCount, 'Postponed or rolled over', $carriedCount > 0 ? 'warn' : 'neutral', null, 'Meetings & Weekly Commitments');
        $r->card('Commitment delivery rate', $dueCount > 0 ? $deliveryRate . '%' : '—', $deliveredCount . ' of ' . $dueCount . ' commitments delivered', $deliveryRate >= 80 ? 'good' : ($deliveryRate < 60 && $dueCount > 0 ? 'warn' : 'neutral'), null, 'Meetings & Weekly Commitments');

        // Table 5.G: Weekly Commitments Due Today
        $commitmentsList = (clone $commitmentsQuery)
            ->select([
                'weekly_commitments.id',
                'weekly_commitments.title',
                'weekly_commitments.status',
                'weekly_commitments.due_date',
                'weekly_commitments.actual_completed_date',
                'weekly_commitments.assignee_user_id',
                'weekly_plans.id as plan_id',
                'weekly_plans.plan_number',
                'weekly_plans.organizational_unit_id',
            ])
            ->orderBy('weekly_commitments.id')
            ->limit($ctx->limit)
            ->get();

        $assigneeNames = Support::userNames($commitmentsList->pluck('assignee_user_id'));
        $planUnits = Support::unitNames($commitmentsList->pluck('organizational_unit_id'));

        $r->section('Weekly commitments due on this day', [
            'employee' => 'Employee',
            'department' => 'Department',
            'title' => 'Commitment Title',
            'due' => 'Due Date',
            'status' => 'Status',
            'completed_at' => 'Completion Date',
            'delivery_status' => 'Delivery Status',
        ], $commitmentsList->map(function ($c) use ($assigneeNames, $planUnits, $deliveredStatuses, $missedStatuses, $carriedStatuses) {
            $status = (string) $c->status;
            $deliveryText = in_array($status, $deliveredStatuses, true) ? 'Delivered' : (in_array($status, $missedStatuses, true) ? 'Missed' : (in_array($status, $carriedStatuses, true) ? 'Carried Over' : 'In Progress'));

            return [
                'employee' => $c->assignee_user_id ? ($assigneeNames[(int) $c->assignee_user_id] ?? '—') : 'Unassigned',
                'department' => $planUnits[(int) $c->organizational_unit_id] ?? '—',
                'title' => Support::link($c->title, '/weekly-plans/' . $c->plan_id),
                'due' => Support::date($c->due_date),
                'status' => Support::humanize($c->status),
                'completed_at' => $c->actual_completed_date ? Support::date($c->actual_completed_date) : '—',
                'delivery_status' => $deliveryText,
            ];
        })->all(), 'Weekly commitments and sprint deliverables due for completion on ' . $day . '.');

        // Collect missed commitments for Attention Required
        foreach ($commitmentsList as $c) {
            if (in_array((string) $c->status, $missedStatuses, true)) {
                $attentionItems[] = [
                    'type' => 'Missed Commitment',
                    'reference' => Support::link($c->title, '/weekly-plans/' . $c->plan_id),
                    'department' => $planUnits[(int) $c->organizational_unit_id] ?? '—',
                    'severity' => 'High',
                    'delay' => 'Commitment Missed',
                    'owner' => $c->assignee_user_id ? ($assigneeNames[(int) $c->assignee_user_id] ?? '—') : 'Unassigned',
                ];
            }
        }

        // Unit roll-up for commitments
        $unitDelivered = (clone $commitmentsQuery)->whereIn('weekly_commitments.status', $deliveredStatuses)->selectRaw('weekly_plans.organizational_unit_id as uid, count(*) as c')->groupBy('weekly_plans.organizational_unit_id')->pluck('c', 'uid')->all();
        foreach ($unitDelivered as $uid => $cnt) {
            $u = (int) $uid;
            if ($u <= 0) {
                continue;
            }
            $unitMetrics[$u] ??= [];
            $unitMetrics[$u]['commitments_delivered'] = (int) $cnt;
        }

        if ($dueCount > 0) {
            $insights[] = [
                'observation' => 'Weekly Commitment Fulfillment',
                'evidence' => $deliveredCount . ' of ' . $dueCount . ' weekly commitment(s) delivered today (Delivery rate: ' . $deliveryRate . '%). ' . $missedCount . ' missed.',
            ];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $unitMetrics
     * @param  list<array{observation: string, evidence: string}>  $insights
     * @param  list<array<string, mixed>>  $attentionItems
     */
    private function addWorkforce(
        ReportResult $r,
        ReportQueries $q,
        ReportContext $ctx,
        string $day,
        string $prevDay,
        array &$unitMetrics,
        array &$insights,
        array &$attentionItems,
    ): void {
        $user = $ctx->user;
        $totalStaff = $q->employees()->where('employee_profiles.employment_status', 'active')->count();

        $attRecords = $q->attendance()->where('attendance_records.work_date', $day)->get();
        $presentCount = $attRecords->filter(fn($a) => $a->status === 'present' || $a->check_in_at !== null)->count();
        $absentCount = $attRecords->filter(fn($a) => $a->status === 'absent')->count();
        $lateCount = $attRecords->filter(fn($a) => (int) ($a->late_minutes ?? 0) > 0)->count();

        // Approved Leave on this day
        $leaveRows = collect();
        if ($user->can('leave.view')) {
            $leaveRows = $q->leave()
                ->join('employee_profiles as e', 'e.id', '=', 'leave_requests.employee_profile_id')
                ->join('leave_types as lt', 'lt.id', '=', 'leave_requests.leave_type_id')
                ->where('leave_requests.status', 'approved')
                ->where('leave_requests.start_date', '<=', $day)
                ->whereRaw('coalesce(leave_requests.actual_return_date, leave_requests.end_date) >= ?', [$day])
                ->select([
                    'e.id as employee_id',
                    'e.full_name',
                    'e.organizational_unit_id',
                    'lt.name as leave_type',
                    'leave_requests.start_date',
                    'leave_requests.end_date',
                    'leave_requests.status',
                ])
                ->orderBy('e.full_name')
                ->limit($ctx->limit)
                ->get();
        }
        $leaveCount = $leaveRows->count();

        // Pending attendance corrections
        $pendingCorrections = DB::table('attendance_correction_requests')
            ->where('status', 'pending')
            ->count();

        $attRate = $totalStaff > 0 ? round(($presentCount / max(1, $totalStaff - $leaveCount)) * 100, 1) : 0.0;

        // Cards: Employee & HR Overview
        $r->card('Total active staff', $totalStaff, 'Current active headcount', 'neutral', null, 'Employee & HR Overview');
        $r->card('Employees present today', $presentCount, 'Clocked in or marked present', 'good', null, 'Employee & HR Overview');
        $r->card('Employees absent today', $absentCount, 'Unscheduled absences', $absentCount > 0 ? 'warn' : 'good', null, 'Employee & HR Overview');
        $r->card('Late arrivals today', $lateCount, 'Clocked in after shift schedule', $lateCount > 0 ? 'warn' : 'good', null, 'Employee & HR Overview');
        $r->card('Staff on approved leave', $leaveCount, 'Active approved leaves spanning ' . $day, 'neutral', null, 'Employee & HR Overview');
        $r->card('Pending attendance corrections', $pendingCorrections, 'Requests awaiting manager review', $pendingCorrections > 0 ? 'warn' : 'good', null, 'Employee & HR Overview');
        $r->card('Daily attendance rate', $totalStaff > 0 ? $attRate . '%' : '—', $presentCount . ' present of ' . (max(1, $totalStaff - $leaveCount)) . ' scheduled workforce', $attRate >= 90 ? 'good' : ($attRate < 75 ? 'bad' : 'warn'), null, 'Employee & HR Overview');

        // Charts: Daily Attendance Overview (Donut)
        $r->chart('Daily attendance overview', [
            ['key' => 'present', 'label' => 'Present', 'value' => $presentCount],
            ['key' => 'on_leave', 'label' => 'On Approved Leave', 'value' => $leaveCount],
            ['key' => 'late', 'label' => 'Late Arrivals', 'value' => $lateCount],
            ['key' => 'absent', 'label' => 'Absent', 'value' => $absentCount],
        ], 'donut');

        // Table 5.H: Employees on Approved Leave
        $leaveUnits = Support::unitNames($leaveRows->pluck('organizational_unit_id'));
        $r->section('Employees on approved leave', [
            'employee' => 'Employee',
            'department' => 'Department',
            'leave_type' => 'Leave Type',
            'start_date' => 'Start Date',
            'end_date' => 'End Date',
            'status' => 'Status',
        ], $leaveRows->map(fn($l) => [
                'employee' => Support::link((string) $l->full_name, '/employees/' . $l->employee_id),
                'department' => $leaveUnits[(int) $l->organizational_unit_id] ?? '—',
                'leave_type' => $l->leave_type,
                'start_date' => Support::date($l->start_date),
                'end_date' => Support::date($l->end_date),
                'status' => Support::humanize($l->status),
            ])->all(), 'Employees with approved leave requests active on ' . $day . '.');

        // Table 5.I: Attendance Today
        $attDetails = $q->attendance()
            ->join('employee_profiles as e', 'e.id', '=', 'attendance_records.employee_profile_id')
            ->where('attendance_records.work_date', $day)
            ->select([
                'e.id as employee_id',
                'e.full_name',
                'e.organizational_unit_id',
                'attendance_records.status',
                'attendance_records.check_in_at',
                'attendance_records.check_out_at',
                'attendance_records.late_minutes',
            ])
            ->orderBy('e.full_name')
            ->limit($ctx->limit)
            ->get();

        $attUnits = Support::unitNames($attDetails->pluck('organizational_unit_id'));
        $r->section('Employee attendance on this day', [
            'employee' => 'Employee',
            'department' => 'Department',
            'status' => 'Attendance Status',
            'check_in' => 'Check-in Time',
            'check_out' => 'Check-out Time',
            'late_minutes' => 'Late Minutes',
            'working_hours' => 'Working Hours',
        ], $attDetails->map(function ($a) {
            $workingHours = '—';
            if ($a->check_in_at && $a->check_out_at) {
                $mins = CarbonImmutable::parse($a->check_in_at)->diffInMinutes(CarbonImmutable::parse($a->check_out_at));
                $workingHours = round($mins / 60, 1) . ' hrs';
            } elseif ($a->check_in_at) {
                $workingHours = 'Clocked In';
            }

            return [
                'employee' => Support::link((string) $a->full_name, '/employees/' . $a->employee_id),
                'department' => $a->organizational_unit_id ? (Support::unitNames([$a->organizational_unit_id])[(int) $a->organizational_unit_id] ?? '—') : '—',
                'status' => Support::humanize($a->status),
                'check_in' => $a->check_in_at ? Support::time($a->check_in_at) : '—',
                'check_out' => $a->check_out_at ? Support::time($a->check_out_at) : '—',
                'late_minutes' => (int) ($a->late_minutes ?? 0) > 0 ? (int) $a->late_minutes . ' mins' : '0 mins',
                'working_hours' => $workingHours,
            ];
        })->all(), 'Detailed clock-in, clock-out, tardiness, and logged shifts for ' . $day . '.');

        // Department metrics for staff
        $unitStaffCounts = $q->employees()->where('employee_profiles.employment_status', 'active')->selectRaw('employee_profiles.organizational_unit_id as uid, count(*) as c')->groupBy('employee_profiles.organizational_unit_id')->pluck('c', 'uid')->all();
        $unitPresentCounts = $attDetails->filter(fn($a) => $a->status === 'present' || $a->check_in_at !== null)->groupBy('organizational_unit_id');

        foreach ($unitStaffCounts as $uid => $cnt) {
            $u = (int) $uid;
            if ($u <= 0) {
                continue;
            }
            $unitMetrics[$u] ??= [];
            $unitMetrics[$u]['total_staff'] = (int) $cnt;
            $unitMetrics[$u]['present'] = $unitPresentCounts->get($u)?->count() ?? 0;
        }

        if ($lateCount > 0) {
            $insights[] = [
                'observation' => 'Punctuality & Lateness Rate',
                'evidence' => $lateCount . ' employee(s) arrived late on ' . $day . '. Cumulative late arrivals warrant schedule adjustments.',
            ];
        }
    }

    private function addTimesheets(ReportResult $r, ReportQueries $q, ReportContext $ctx, string $day): void
    {
        $timeEntries = $q->timeEntries()
            ->where('time_entries.entry_date', $day)
            ->join('users', 'users.id', '=', 'time_entries.user_id')
            ->leftJoin('projects', 'projects.id', '=', 'time_entries.project_id')
            ->leftJoin('tasks', 'tasks.id', '=', 'time_entries.task_id')
            ->select([
                'time_entries.id',
                'time_entries.hours',
                'time_entries.is_billable',
                'time_entries.description',
                'users.id as user_id',
                'users.name as user_name',
                'projects.id as project_id',
                'projects.project_number',
                'projects.name as project_name',
                'tasks.id as task_id',
                'tasks.task_number',
                'tasks.title as task_title',
                'timesheets.id as timesheet_id',
                'timesheets.status as timesheet_status',
            ])
            ->limit($ctx->limit)
            ->get();

        $totalHours = (float) $timeEntries->sum('hours');
        $distinctUsers = $timeEntries->pluck('user_id')->unique()->count();
        $distinctProjects = $timeEntries->pluck('project_id')->filter()->unique()->count();

        $r->card('Total logged hours', $totalHours . ' hrs', 'Recorded for ' . $day, 'neutral', null, 'Timesheet & Capacity Monitoring');
        $r->card('Staff logging hours', $distinctUsers, 'Employees with timesheet entries', 'neutral', null, 'Timesheet & Capacity Monitoring');
        $r->card('Active projects logged', $distinctProjects, 'Projects with recorded effort', 'neutral', null, 'Timesheet & Capacity Monitoring');

        $r->section('Timesheet & logged hours on this day', [
            'employee' => 'Employee',
            'project' => 'Project',
            'task' => 'Task',
            'hours' => 'Logged Hours',
            'billable' => 'Billable',
            'timesheet_status' => 'Timesheet Status',
        ], $timeEntries->map(fn($e) => [
                'employee' => $e->user_name,
                'project' => $e->project_number ? Support::link($e->project_number . ' · ' . $e->project_name, '/projects/' . $e->project_id) : '—',
                'task' => $e->task_number ? Support::link($e->task_number . ' · ' . $e->task_title, '/tasks/' . $e->task_id) : '—',
                'hours' => $e->hours . ' hrs',
                'billable' => $e->is_billable ? 'Billable' : 'Non-billable',
                'timesheet_status' => Support::humanize($e->timesheet_status),
            ])->all(), 'Project and task work hours logged by staff members for ' . $day . '.');
    }

    private function addDocuments(ReportResult $r, ReportQueries $q, ReportContext $ctx, string $day): void
    {
        $docs = $q->documents()
            ->where(fn($w) => $w->whereIn('business_documents.status', ['in_review', 'draft', 'pending_approval'])
                ->orWhere(fn($exp) => $exp->whereNotNull('business_documents.review_due_on')->where('business_documents.review_due_on', '<=', CarbonImmutable::parse($day)->addDays(30)->toDateString()))
                ->orWhere(fn($exp2) => $exp2->whereNotNull('business_documents.expires_on')->where('business_documents.expires_on', '<=', CarbonImmutable::parse($day)->addDays(30)->toDateString())))
            ->select([
                'business_documents.id',
                'business_documents.document_number',
                'business_documents.title',
                'business_documents.status',
                'business_documents.confidentiality',
                'business_documents.review_due_on',
                'business_documents.expires_on',
                'business_documents.current_version',
                'business_documents.organizational_unit_id',
            ])
            ->limit($ctx->limit)
            ->get();

        $unitNames = Support::unitNames($docs->pluck('organizational_unit_id'));
        $pendingApproval = $docs->filter(fn($d) => in_array($d->status, ['in_review', 'pending_approval'], true))->count();
        $reviewDue = $docs->filter(fn($d) => $d->review_due_on && $d->review_due_on <= CarbonImmutable::parse($day)->addDays(30)->toDateString())->count();

        $r->card('Documents pending review', $pendingApproval, 'Policies / SOPs in review', $pendingApproval > 0 ? 'warn' : 'neutral', null, 'Document Compliance & Governance');
        $r->card('Documents review due (<30d)', $reviewDue, 'SOPs expiring or due for review', $reviewDue > 0 ? 'warn' : 'good', null, 'Document Compliance & Governance');

        $r->section('Controlled document review & expiry due', [
            'number' => 'Document #',
            'title' => 'Title',
            'department' => 'Department',
            'status' => 'Status',
            'confidentiality' => 'Confidentiality',
            'review_due' => 'Next Review / Expiry',
            'version' => 'Version',
        ], $docs->map(fn($d) => [
                'number' => Support::link($d->document_number ?: 'DOC-' . $d->id, '/documents/' . $d->id),
                'title' => $d->title,
                'department' => $unitNames[(int) $d->organizational_unit_id] ?? '—',
                'status' => Support::humanize($d->status),
                'confidentiality' => Support::humanize($d->confidentiality),
                'review_due' => Support::date($d->review_due_on ?: $d->expires_on),
                'version' => 'v' . $d->current_version,
            ])->all(), 'ISO policies, SOPs, and contracts awaiting approval or due for mandatory periodic review.');
    }

    /**
     * @param  array<int, array<string, mixed>>  $unitMetrics
     */
    private function addDepartmentComparison(ReportResult $r, array $unitMetrics, bool $canSeeUnits): void
    {
        if ($unitMetrics === []) {
            return;
        }

        $units = DB::table('organizational_units')
            ->whereIn('id', array_keys($unitMetrics))
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        $rows = [];
        $deptChartRows = [];

        foreach ($unitMetrics as $uid => $m) {
            $unit = $units->get((int) $uid);
            if (!$unit) {
                continue;
            }

            $due = (int) ($m['tasks_due'] ?? 0);
            $done = (int) ($m['tasks_completed'] ?? 0);
            $overdue = (int) ($m['tasks_overdue'] ?? 0);
            $blocked = (int) ($m['tasks_blocked'] ?? 0);
            $openTicks = (int) ($m['open_tickets'] ?? 0);
            $highTicks = (int) ($m['high_tickets'] ?? 0);
            $meetings = (int) ($m['meetings'] ?? 0);
            $commitments = (int) ($m['commitments_delivered'] ?? 0);
            $staff = (int) ($m['total_staff'] ?? 0);
            $present = (int) ($m['present'] ?? 0);

            $compRate = ($due + $done) > 0 ? round(($done / ($due + $done)) * 100, 1) . '%' : ($done > 0 ? '100%' : '—');

            $deptName = (string) $unit->name;
            $rows[] = [
                'department' => $canSeeUnits ? Support::link($deptName, '/organizational-units/' . $unit->id) : $deptName,
                'total_staff' => $staff > 0 ? $staff : '—',
                'present' => $staff > 0 ? $present . ' (' . round(($present / max(1, $staff)) * 100) . '%)' : '—',
                'tasks_due' => $due,
                'tasks_completed' => $done,
                'tasks_overdue' => $overdue,
                'tasks_blocked' => $blocked,
                'open_tickets' => $openTicks,
                'high_tickets' => $highTicks,
                'meetings' => $meetings,
                'commitments_delivered' => $commitments,
                'completion_rate' => $compRate,
            ];

            $deptChartRows[] = [
                'key' => (string) $uid,
                'label' => $deptName,
                'values' => [
                    'due' => $due,
                    'done' => $done,
                    'overdue' => $overdue,
                    'tickets' => $openTicks,
                ],
            ];
        }

        if ($rows !== []) {
            $r->section('Department-level daily operational summary', [
                'department' => 'Department',
                'total_staff' => 'Staff',
                'present' => 'Present',
                'tasks_due' => 'Tasks Due',
                'tasks_completed' => 'Tasks Done',
                'tasks_overdue' => 'Overdue',
                'tasks_blocked' => 'Blocked',
                'open_tickets' => 'Open Tickets',
                'high_tickets' => 'High Tickets',
                'meetings' => 'Meetings',
                'commitments_delivered' => 'Commitments',
                'completion_rate' => 'Completion Rate',
            ], $rows, 'Cross-functional operational performance comparison across departments.');

            $r->seriesChart('Department Workload & Delivery', $deptChartRows, [
                ['key' => 'due', 'label' => 'Tasks Due', 'color' => '#3b82f6'],
                ['key' => 'done', 'label' => 'Tasks Completed', 'color' => '#10b981'],
                ['key' => 'overdue', 'label' => 'Overdue Tasks', 'color' => '#f59e0b'],
                ['key' => 'tickets', 'label' => 'Open Tickets', 'color' => '#ef4444'],
            ]);
        }
    }

    /**
     * @return array{previous: int|float|string, difference: string, percentChange: ?string, direction: string, tone: string}|null
     */
    private function comparison(
        int|float $current,
        int|float|null $previous,
        bool $lowerIsBetter = false,
        bool $percentagePoints = false,
    ): ?array {
        if ($previous === null) {
            return null;
        }

        $difference = round($current - $previous, 1);
        $direction = $difference > 0 ? 'up' : ($difference < 0 ? 'down' : 'flat');
        $tone = $direction === 'flat'
            ? 'neutral'
            : (($direction === 'up') !== $lowerIsBetter ? 'good' : 'bad');
        $differenceLabel = ($difference > 0 ? '+' : '') . $difference . ($percentagePoints ? ' pp' : '');
        $percentChange = $previous == 0
            ? null
            : (($difference > 0 ? '+' : '') . round($difference / abs($previous) * 100, 1) . '%');
        $previousLabel = $percentagePoints ? round($previous) . '%' : (string) $previous;

        return [
            'previous' => $previousLabel,
            'difference' => $differenceLabel,
            'percentChange' => $percentChange,
            'direction' => $direction,
            'tone' => $tone,
        ];
    }
}
