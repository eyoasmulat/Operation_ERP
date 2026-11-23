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

/** Management view across modules. A section appears only when the reader may see that module. */
final class MonthlyManagementReport extends Report
{
    public function key(): string
    {
        return 'monthly-management';
    }

    public function title(): string
    {
        return 'Monthly management report';
    }

    public function description(): string
    {
        return 'Projects, tasks, tickets, weekly delivery, CRM and people for the month, with the previous month alongside.';
    }

    public function group(): string
    {
        return 'Management';
    }

    public function filters(): array
    {
        return ['period', 'unit'];
    }

    public function defaultPreset(): string
    {
        return 'last_month';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $queries = $this->queries($ctx);
        $user = $ctx->user;
        $current = $ctx->hasPeriod() ? [$ctx->from, $ctx->to] : null;
        $previous = $this->comparisonPeriod($ctx);
        $result = ReportResult::make()->skipSectionCharts();
        $unitMetrics = [];
        $insights = [];

        if ($user->can('projects.view')) {
            $this->addProjects($result, $queries, $ctx, $current, $previous, $unitMetrics, $insights);
        }

        if ($user->can('tasks.view')) {
            $this->addTasks($result, $queries, $ctx, $current, $previous, $unitMetrics, $insights);
        }

        if ($user->can('tickets.view')) {
            $this->addTickets($result, $queries, $ctx, $current, $previous, $unitMetrics, $insights);
        }

        if ($user->can('weekly_plans.view') && $ctx->hasPeriod()) {
            $this->addCommitments($result, $queries, $ctx, $current, $previous, $unitMetrics, $insights);
        }

        if ($user->can('crm_opportunities.view') || $user->can('crm_leads.view')) {
            if ($ctx->unitId === null) {
                $this->addCrm($result, $queries, $ctx, $current, $previous);
            } else {
                $result->note('CRM figures are omitted for a department filter because CRM records do not store an organizational unit.');
            }
        }

        if ($user->can('reports.view_hr') && $user->can('employees.view')) {
            $this->addPeople($result, $queries, $ctx, $current, $unitMetrics);
        }

        $this->addDepartmentComparison($result, $unitMetrics, $user->can('organizational_units.view'));

        if (!$result->hasContent()) {
            $result->note('Your role does not include access to any module covered by this report.');
        } else {
            $previousLabel = $previous === null
                ? 'not available for this date selection'
                : $previous[0]->format('j M Y') . ' – ' . $previous[1]->format('j M Y');
            $result->note('Comparison period: ' . $previousLabel . '. Percentage changes are omitted when the previous value is zero; rate differences are shown in percentage points.');
            $result->note('Current active headcount, open work, and backlog are snapshots as of today. CRM records do not store an organizational unit, so CRM figures are excluded when a department filter is selected.');
        }

        return $result;
    }

    /**
     * @param  array{0: ?CarbonImmutable, 1: ?CarbonImmutable}|null  $current
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $previous
     * @param  array<int, array<string, int>>  $unitMetrics
     * @param  list<array{observation: string, evidence: string}>  $insights
     */
    private function addProjects(
        ReportResult $result,
        ReportQueries $queries,
        ReportContext $ctx,
        ?array $current,
        ?array $previous,
        array &$unitMetrics,
        array &$insights,
    ): void {
        $projects = $queries->projects();
        $byStatus = (clone $projects)->selectRaw('projects.status as status, count(*) as c')->groupBy('projects.status')->get();
        $counts = $byStatus->pluck('c', 'status')->map(fn($count) => (int) $count)->all();
        $completed = $this->countInRange((clone $projects)->where('projects.status', 'completed'), 'projects.actual_end_date', $current);
        $completedBefore = $previous === null ? null : $this->countInRange(
            (clone $projects)->where('projects.status', 'completed'),
            'projects.actual_end_date',
            $previous,
        );
        $active = (int) ($counts['active'] ?? 0);
        $atRisk = (int) ($counts['at_risk'] ?? 0);
        $delayed = (clone $projects)
            ->whereNotIn('projects.status', ['completed', 'cancelled', 'draft'])
            ->where('projects.planned_end_date', '<', $ctx->todayDate())
            ->count();
        $dueInPeriod = $this->countInRange(
            (clone $projects)->whereNotIn('projects.status', ['completed', 'cancelled', 'draft']),
            'projects.planned_end_date',
            $current,
        );
        $completedRange = (clone $projects)->where('projects.status', 'completed')->whereNotNull('projects.actual_end_date');
        $completedOnTime = $this->countInRange(
            (clone $completedRange)->whereColumn('projects.actual_end_date', '<=', 'projects.planned_end_date'),
            'projects.actual_end_date',
            $current,
        );
        $completedWithDates = $this->countInRange($completedRange, 'projects.actual_end_date', $current);
        $onTimeRate = $completedWithDates > 0 ? $completedOnTime / $completedWithDates * 100 : null;
        $previousOnTime = $previous === null ? null : $this->onTimeProjectRate(clone $completedRange, $previous);

        $result
            ->card('Active projects', $active, 'Current status snapshot', 'neutral', null, 'Executive summary')
            ->card('Projects completed', $completed, 'Completed during the selected period', 'good', $this->comparison($completed, $completedBefore), 'Executive summary')
            ->card('Projects at risk', $atRisk, 'Current status snapshot', $atRisk > 0 ? 'bad' : 'good', null, 'Executive summary')
            ->card('Projects past planned end', $delayed, 'Open projects beyond their planned end date', $delayed > 0 ? 'warn' : 'good', null, 'Project performance')
            ->card('Projects due in period', $dueInPeriod, 'Open projects planned to end during this period', 'neutral', null, 'Project performance')
            ->card(
                'Project on-time completion',
                $completedWithDates > 0 ? Support::pct($completedOnTime, $completedWithDates) : '—',
                $completedOnTime . ' of ' . $completedWithDates . ' completed projects had an actual end date on or before plan',
                $onTimeRate !== null && $onTimeRate < 80 ? 'warn' : 'good',
                $onTimeRate === null ? null : $this->comparison($onTimeRate, $previousOnTime, false, true),
                'Project performance',
            );

        $statusPoints = $byStatus->map(fn($row) => [
            'key' => (string) $row->status,
            'label' => Support::statusLabel('project', (string) $row->status),
            'value' => (int) $row->c,
        ])->all();

        if ($statusPoints !== []) {
            $result->chart('Project status distribution', $statusPoints, 'donut');
        }

        $result->chart('Projects completed by period', [
            ['key' => 'current', 'label' => $this->rangeLabel($current, 'Selected period'), 'value' => $completed],
            ...($completedBefore === null ? [] : [
                [
                    'key' => 'previous',
                    'label' => $this->rangeLabel($previous, 'Previous period'),
                    'value' => $completedBefore,
                ]
            ]),
        ], 'column');

        $result->section('Projects by status', ['status' => 'Status', 'count' => 'Projects'], $byStatus->map(fn($row) => [
            'status' => Support::statusLabel('project', (string) $row->status),
            'count' => (int) $row->c,
        ])->all());

        $attentionQuery = (clone $projects)
            ->where(fn($where) => $where->where('projects.status', 'at_risk')
                ->orWhere(fn($overdue) => $overdue
                    ->whereNotIn('projects.status', ['completed', 'cancelled', 'draft'])
                    ->where('projects.planned_end_date', '<', $ctx->todayDate())))
            ->select([
                'projects.id',
                'projects.project_number',
                'projects.name',
                'projects.status',
                'projects.organizational_unit_id',
                'projects.planned_end_date',
                'projects.owner_user_id',
                'projects.lead_user_id',
            ])
            ->orderBy('projects.planned_end_date')
            ->limit($ctx->limit + 1)
            ->get();
        $truncated = $attentionQuery->count() > $ctx->limit;
        $attention = $attentionQuery->take($ctx->limit);
        $projectIds = $attention->pluck('id')->map(fn($id) => (int) $id)->all();
        $people = Support::userNames($attention->map(fn($project) => $project->lead_user_id ?: $project->owner_user_id));
        $units = Support::unitNames($attention->pluck('organizational_unit_id'));
        $progress = collect();
        $highRisks = collect();

        if ($projectIds !== [] && $ctx->user->can('tasks.view')) {
            $progress = $queries->tasks()
                ->whereIn('tasks.project_id', $projectIds)
                ->where('tasks.status', '<>', 'cancelled')
                ->selectRaw(
                    'tasks.project_id as project_id, sum(tasks.progress_weight) as weight_total, '
                    . "sum(case when tasks.status = 'completed' then tasks.progress_weight else 0 end) as weight_done",
                )
                ->groupBy('tasks.project_id')
                ->get()
                ->keyBy(fn($row) => (int) $row->project_id);
        }

        if ($projectIds !== []) {
            $highRisks = $queries->risks()
                ->whereIn('project_risks.project_id', $projectIds)
                ->whereNotIn('project_risks.status', Support::riskClosed())
                ->selectRaw(
                    'project_risks.project_id as project_id, '
                    . 'sum(case when project_risks.probability * project_risks.impact >= ? then 1 else 0 end) as high',
                    [(int) config('reports.risk.high_score', 15)],
                )
                ->groupBy('project_risks.project_id')
                ->get()
                ->keyBy(fn($row) => (int) $row->project_id);
        }

        $attentionRows = $attention->map(function ($project) use ($ctx, $people, $units, $progress, $highRisks): array {
            $id = (int) $project->id;
            $taskProgress = $progress->get($id);
            $weightTotal = (float) ($taskProgress->weight_total ?? 0);
            $lateDays = max(0, (int) Support::days($project->planned_end_date, $ctx->todayDate()));
            $riskCount = (int) ($highRisks->get($id)->high ?? 0);

            return [
                'project' => Support::link($project->project_number . ' · ' . $project->name, '/projects/' . $project->id),
                'manager' => $people[(int) ($project->lead_user_id ?: $project->owner_user_id)] ?? '—',
                'department' => $units[(int) $project->organizational_unit_id] ?? '—',
                'status' => Support::statusLabel('project', (string) $project->status),
                'planned_end' => Support::date($project->planned_end_date),
                'progress' => $weightTotal > 0 ? round((float) $taskProgress->weight_done / $weightTotal * 100) . '%' : '—',
                'delay_days' => $lateDays,
                'risk_level' => $riskCount > 0 || $project->status === 'at_risk' ? 'High' : ($lateDays > 0 ? 'Elevated' : 'Watch'),
            ];
        })->all();

        $result->section(
            'Projects needing attention',
            [
                'project' => 'Project',
                'manager' => 'Project manager',
                'department' => 'Department',
                'status' => 'Status',
                'planned_end' => 'Planned end',
                'progress' => 'Weighted task progress',
                'delay_days' => 'Delay days',
                'risk_level' => 'Risk level',
            ],
            $attentionRows,
            $ctx->user->can('tasks.view')
            ? 'Progress uses visible project tasks and their configured progress weights. Risk level is based on project status, open risks, and schedule delay.'
            : 'Task progress is not shown because your role cannot view tasks. Risk level is based on project status, open risks, and schedule delay.',
            $truncated,
        );

        $unitRows = (clone $projects)
            ->select('projects.organizational_unit_id')
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(case when projects.status = 'active' then 1 else 0 end) as active")
            ->selectRaw("sum(case when projects.status = 'at_risk' then 1 else 0 end) as at_risk")
            ->selectRaw('sum(case when projects.status = ? and ' . $this->rangeCondition('projects.actual_end_date', $current)[0] . ' then 1 else 0 end) as completed', [
                'completed',
                ...$this->rangeCondition('projects.actual_end_date', $current)[1],
            ])
            ->groupBy('projects.organizational_unit_id')
            ->get();

        foreach ($unitRows as $row) {
            $unitMetrics[(int) $row->organizational_unit_id] = [
                ...($unitMetrics[(int) $row->organizational_unit_id] ?? []),
                'active_projects' => (int) $row->active,
                'completed_projects' => (int) $row->completed,
                'at_risk_projects' => (int) $row->at_risk,
            ];
        }

        if ($delayed > 0) {
            $insights[] = ['observation' => 'Projects are past their planned end date.', 'evidence' => $delayed . ' open projects are currently overdue.'];
        }
    }

    /**
     * @param  array{0: ?CarbonImmutable, 1: ?CarbonImmutable}|null  $current
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $previous
     * @param  array<int, array<string, int>>  $unitMetrics
     * @param  list<array{observation: string, evidence: string}>  $insights
     */
    private function addTasks(
        ReportResult $result,
        ReportQueries $queries,
        ReportContext $ctx,
        ?array $current,
        ?array $previous,
        array &$unitMetrics,
        array &$insights,
    ): void {
        $tasks = $queries->tasks();
        $created = $this->countInRange(clone $tasks, 'tasks.created_at', $current, true);
        $createdBefore = $previous === null ? null : $this->countInRange(clone $tasks, 'tasks.created_at', $previous, true);
        $completedQuery = (clone $tasks)->where('tasks.status', 'completed')->whereNotNull('tasks.completed_at');
        $completed = $this->countInRange(clone $completedQuery, 'tasks.completed_at', $current, true);
        $completedBefore = $previous === null ? null : $this->countInRange(clone $completedQuery, 'tasks.completed_at', $previous, true);
        $closed = Support::taskClosed();
        $overdueQuery = (clone $tasks)->whereNotIn('tasks.status', $closed)->where('tasks.due_date', '<', $ctx->todayDate());
        $overdue = $overdueQuery->count();
        $dueTasks = (clone $tasks)->where('tasks.status', '<>', 'cancelled');
        $dueCount = $this->countInRange(clone $dueTasks, 'tasks.due_date', $current);
        $completedByEnd = clone $dueTasks;

        if ($current !== null) {
            $completedByEnd->where('tasks.completed_at', '<=', $current[1]->format('Y-m-d') . ' 23:59:59');
        }

        $completedDueCount = $this->countInRange(
            (clone $completedByEnd)->where('tasks.status', 'completed'),
            'tasks.due_date',
            $current,
        );
        $completionRate = $dueCount > 0 ? $completedDueCount / $dueCount * 100 : null;
        $previousDueCount = $previous === null ? null : $this->countInRange(clone $dueTasks, 'tasks.due_date', $previous);
        $previousCompletedDue = null;

        if ($previous !== null) {
            $previousCompletedDueQuery = (clone $dueTasks)
                ->where('tasks.status', 'completed')
                ->where('tasks.completed_at', '<=', $previous[1]->format('Y-m-d') . ' 23:59:59');
            $previousCompletedDue = $this->countInRange($previousCompletedDueQuery, 'tasks.due_date', $previous);
        }

        $previousCompletionRate = $previousDueCount > 0 && $previousCompletedDue !== null
            ? $previousCompletedDue / $previousDueCount * 100
            : null;
        [$onTime, $finished] = $this->taskOnTimeCounts(clone $completedQuery, $current);
        [$previousOnTime, $previousFinished] = $previous === null
            ? [null, null]
            : $this->taskOnTimeCounts(clone $completedQuery, $previous);
        $onTimeRate = $finished > 0 ? $onTime / $finished * 100 : null;
        $previousOnTimeRate = $previousFinished > 0 ? $previousOnTime / $previousFinished * 100 : null;

        $result
            ->card('Tasks created', $created, 'Created during the selected period', 'neutral', $this->comparison($created, $createdBefore), 'Executive summary')
            ->card('Tasks completed', $completed, 'Completed during the selected period', 'good', $this->comparison($completed, $completedBefore), 'Executive summary')
            ->card('Overdue tasks', $overdue, 'Open tasks past their current due date', $overdue > 0 ? 'warn' : 'good', null, 'Executive summary')
            ->card(
                'Task completion rate',
                $completionRate === null ? '—' : Support::pct($completedDueCount, $dueCount),
                $completedDueCount . ' of ' . $dueCount . ' non-cancelled tasks due in the period were completed by period end',
                'neutral',
                $completionRate === null ? null : $this->comparison($completionRate, $previousCompletionRate, false, true),
                'Task performance',
            )
            ->card(
                'Task on-time completion',
                $onTimeRate === null ? '—' : Support::pct($onTime, $finished),
                $onTime . ' of ' . $finished . ' completed tasks with a due date were on time',
                $onTimeRate !== null && $onTimeRate < 80 ? 'warn' : 'good',
                $onTimeRate === null ? null : $this->comparison($onTimeRate, $previousOnTimeRate, false, true),
                'Task performance',
            );

        $taskPoints = [
            ['key' => 'selected-created', 'label' => $this->rangeLabel($current, 'Selected period') . ' · created', 'value' => $created],
            ['key' => 'selected-completed', 'label' => $this->rangeLabel($current, 'Selected period') . ' · completed', 'value' => $completed],
        ];

        if ($previous !== null) {
            $taskPoints[] = ['key' => 'previous-created', 'label' => $this->rangeLabel($previous, 'Previous period') . ' · created', 'value' => $createdBefore ?? 0];
            $taskPoints[] = ['key' => 'previous-completed', 'label' => $this->rangeLabel($previous, 'Previous period') . ' · completed', 'value' => $completedBefore ?? 0];
        }

        $result->chart('Task volume by period', $taskPoints, 'column');

        $visibleProjects = $queries->projects()->select(['projects.id', 'projects.name']);
        $overdueRows = $overdueQuery
            ->leftJoinSub($visibleProjects, 'visible_projects', 'visible_projects.id', '=', 'tasks.project_id')
            ->select([
                'tasks.id',
                'tasks.task_number',
                'tasks.title',
                'tasks.project_id',
                'tasks.assignee_user_id',
                'tasks.organizational_unit_id',
                'tasks.due_date',
                'tasks.status',
                'visible_projects.name as project_name',
            ])
            ->orderBy('tasks.due_date')
            ->limit($ctx->limit + 1)
            ->get();
        $truncated = $overdueRows->count() > $ctx->limit;
        $overdueRows = $overdueRows->take($ctx->limit);
        $people = Support::userNames($overdueRows->pluck('assignee_user_id'));
        $units = Support::unitNames($overdueRows->pluck('organizational_unit_id'));
        $rows = $overdueRows->map(fn($task) => [
            'task' => Support::link($task->task_number . ' · ' . $task->title, '/tasks/' . $task->id),
            'project' => $task->project_name === null ? '—' : Support::link($task->project_name, '/projects/' . $task->project_id),
            'assignee' => $people[(int) $task->assignee_user_id] ?? 'Unassigned',
            'department' => $units[(int) $task->organizational_unit_id] ?? '—',
            'due_date' => Support::date($task->due_date),
            'days_overdue' => max(0, (int) Support::days($task->due_date, $ctx->todayDate())),
            'status' => Support::statusLabel('task', (string) $task->status),
        ])->all();
        $result->section('Overdue tasks', [
            'task' => 'Task',
            'project' => 'Project',
            'assignee' => 'Assigned employee',
            'department' => 'Department',
            'due_date' => 'Due date',
            'days_overdue' => 'Days overdue',
            'status' => 'Status',
        ], $rows, 'Open tasks currently past their due date.', $truncated);

        [$createdCondition, $createdBindings] = $this->rangeCondition('tasks.created_at', $current, true);
        [$completedCondition, $completedBindings] = $this->rangeCondition('tasks.completed_at', $current, true);
        $unitRows = $queries->tasks()
            ->select('tasks.organizational_unit_id')
            ->selectRaw('sum(case when ' . $createdCondition . ' then 1 else 0 end) as created', $createdBindings)
            ->selectRaw('sum(case when tasks.status = ? and ' . $completedCondition . ' then 1 else 0 end) as completed', [
                'completed',
                ...$completedBindings,
            ])
            ->selectRaw('sum(case when tasks.status not in (' . Support::in($closed) . ') and tasks.due_date < ? then 1 else 0 end) as overdue', [$ctx->todayDate()])
            ->groupBy('tasks.organizational_unit_id')
            ->get();

        foreach ($unitRows as $row) {
            $unitMetrics[(int) $row->organizational_unit_id] = [
                ...($unitMetrics[(int) $row->organizational_unit_id] ?? []),
                'tasks_created' => (int) $row->created,
                'tasks_completed' => (int) $row->completed,
                'overdue_tasks' => (int) $row->overdue,
            ];
        }

        if ($overdue > 0) {
            $insights[] = ['observation' => 'Open tasks are past their due date.', 'evidence' => $overdue . ' accessible tasks are currently overdue.'];
        }
    }

    /**
     * @param  array{0: ?CarbonImmutable, 1: ?CarbonImmutable}|null  $current
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $previous
     * @param  array<int, array<string, int>>  $unitMetrics
     * @param  list<array{observation: string, evidence: string}>  $insights
     */
    private function addTickets(
        ReportResult $result,
        ReportQueries $queries,
        ReportContext $ctx,
        ?array $current,
        ?array $previous,
        array &$unitMetrics,
        array &$insights,
    ): void {
        $tickets = $queries->tickets();
        $opened = $this->countInRange(clone $tickets, 'tickets.reported_on', $current);
        $openedBefore = $previous === null ? null : $this->countInRange(clone $tickets, 'tickets.reported_on', $previous);
        $resolvedQuery = (clone $tickets)->whereNotNull('tickets.resolved_at');
        $resolved = $this->countInRange(clone $resolvedQuery, 'tickets.resolved_at', $current, true);
        $resolvedBefore = $previous === null ? null : $this->countInRange(clone $resolvedQuery, 'tickets.resolved_at', $previous, true);
        $closed = Support::ticketClosed();
        $openQuery = (clone $tickets)->whereNotIn('tickets.status', $closed);
        $openNow = $openQuery->count();
        $highSeverity = (clone $openQuery)->whereIn('tickets.severity', Support::highSeverity())->count();
        $critical = (clone $openQuery)->where('tickets.severity', 'critical')->count();
        $breaches = $this->countInRange(
            (clone $tickets)->where('tickets.sla_breached', true),
            'tickets.sla_breached_at',
            $current,
            true,
        );

        $result
            ->card('Open tickets', $openNow, 'Current backlog', $openNow > 0 ? 'warn' : 'good', null, 'Executive summary')
            ->card('Tickets resolved', $resolved, 'Resolved during the selected period', 'good', $this->comparison($resolved, $resolvedBefore), 'Executive summary')
            ->card('High-severity open tickets', $highSeverity, 'Current open backlog', $highSeverity > 0 ? 'warn' : 'good', null, 'Executive summary')
            ->card('Tickets opened', $opened, 'Reported during the selected period', 'neutral', $this->comparison($opened, $openedBefore, true), 'Ticket performance')
            ->card('Critical open tickets', $critical, 'Severity marked critical', $critical > 0 ? 'bad' : 'good', null, 'Ticket performance')
            ->card('SLA breaches', $breaches, 'Breach timestamps within the selected period', $breaches > 0 ? 'bad' : 'good', null, 'Ticket performance');

        $ticketPoints = [
            ['key' => 'selected-opened', 'label' => $this->rangeLabel($current, 'Selected period') . ' · opened', 'value' => $opened],
            ['key' => 'selected-resolved', 'label' => $this->rangeLabel($current, 'Selected period') . ' · resolved', 'value' => $resolved],
        ];

        if ($previous !== null) {
            $ticketPoints[] = ['key' => 'previous-opened', 'label' => $this->rangeLabel($previous, 'Previous period') . ' · opened', 'value' => $openedBefore ?? 0];
            $ticketPoints[] = ['key' => 'previous-resolved', 'label' => $this->rangeLabel($previous, 'Previous period') . ' · resolved', 'value' => $resolvedBefore ?? 0];
        }

        $result->chart('Ticket volume by period', $ticketPoints, 'column');

        $tableRows = $this->inRange((clone $tickets)->leftJoin('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id'), 'tickets.reported_on', $current)
            ->select([
                'tickets.id',
                'tickets.ticket_number',
                'tickets.title',
                'tickets.severity',
                'tickets.priority',
                'tickets.status',
                'tickets.owner_user_id',
                'tickets.reported_on',
                'tickets.resolved_at',
                'ticket_types.name as category',
            ])
            ->orderByDesc('tickets.reported_on')
            ->limit($ctx->limit + 1)
            ->get();
        $truncated = $tableRows->count() > $ctx->limit;
        $tableRows = $tableRows->take($ctx->limit);
        $people = Support::userNames($tableRows->pluck('owner_user_id'));
        $rows = $tableRows->map(fn($ticket) => [
            'ticket' => Support::link($ticket->ticket_number, '/tickets/' . $ticket->id),
            'subject' => $ticket->title,
            'category' => $ticket->category ?? '—',
            'priority' => Support::humanize($ticket->priority),
            'severity' => Support::humanize($ticket->severity),
            'status' => Support::statusLabel('ticket', (string) $ticket->status),
            'assignee' => $people[(int) $ticket->owner_user_id] ?? 'Unassigned',
            'created' => Support::date($ticket->reported_on),
            'resolved' => $ticket->resolved_at === null ? '—' : substr((string) $ticket->resolved_at, 0, 10),
        ])->all();
        $result->section('Tickets opened in period', [
            'ticket' => 'Ticket number',
            'subject' => 'Subject',
            'category' => 'Category',
            'priority' => 'Priority',
            'severity' => 'Severity',
            'status' => 'Status',
            'assignee' => 'Assigned employee',
            'created' => 'Created',
            'resolved' => 'Resolved',
        ], $rows, null, $truncated);

        [$reportedCondition, $reportedBindings] = $this->rangeCondition('tickets.reported_on', $current);
        $unitRows = $queries->tickets()
            ->select('tickets.organizational_unit_id')
            ->selectRaw('sum(case when ' . $reportedCondition . ' then 1 else 0 end) as opened', $reportedBindings)
            ->selectRaw('sum(case when tickets.status not in (' . Support::in($closed) . ') then 1 else 0 end) as open_now')
            ->groupBy('tickets.organizational_unit_id')
            ->get();

        foreach ($unitRows as $row) {
            if ($row->organizational_unit_id === null) {
                continue;
            }

            $unitMetrics[(int) $row->organizational_unit_id] = [
                ...($unitMetrics[(int) $row->organizational_unit_id] ?? []),
                'tickets_opened' => (int) $row->opened,
                'open_tickets' => (int) $row->open_now,
            ];
        }

        if ($breaches > 0) {
            $insights[] = ['observation' => 'Ticket SLA breaches were recorded.', 'evidence' => $breaches . ' breach timestamps fall within the selected period.'];
        }

        if ($openNow > $opened) {
            $insights[] = ['observation' => 'The current ticket backlog is larger than this period’s new ticket volume.', 'evidence' => $openNow . ' tickets are currently open; ' . $opened . ' were reported in the selected period.'];
        }
    }

    /**
     * @param  array{0: ?CarbonImmutable, 1: ?CarbonImmutable}|null  $current
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $previous
     * @param  array<int, array<string, int>>  $unitMetrics
     * @param  list<array{observation: string, evidence: string}>  $insights
     */
    private function addCommitments(
        ReportResult $result,
        ReportQueries $queries,
        ReportContext $ctx,
        ?array $current,
        ?array $previous,
        array &$unitMetrics,
        array &$insights,
    ): void {
        if ($current === null) {
            return;
        }

        $deliveredStatuses = Support::in(Support::commitmentDelivered());
        $missedStatuses = Support::in(Support::commitmentMissed());
        $carriedStatuses = Support::in(Support::commitmentCarried());
        $totals = $this->commitmentTotals($queries, $current, $deliveredStatuses, $missedStatuses, $carriedStatuses);
        $before = $previous === null ? null : $this->commitmentTotals($queries, $previous, $deliveredStatuses, $missedStatuses, $carriedStatuses);
        $rate = $totals['planned'] > 0 ? $totals['delivered'] / $totals['planned'] * 100 : null;
        $previousRate = $before !== null && $before['planned'] > 0
            ? $before['delivered'] / $before['planned'] * 100
            : null;

        $result
            ->card(
                'Weekly commitment delivery',
                $rate === null ? '—' : Support::pct($totals['delivered'], $totals['planned']),
                $totals['delivered'] . ' of ' . $totals['planned'] . ' commitments marked planned in the period',
                'neutral',
                $rate === null ? null : $this->comparison($rate, $previousRate, false, true),
                'Executive summary',
            )
            ->card('Commitments planned', $totals['planned'], null, 'neutral', null, 'Weekly delivery')
            ->card('Commitments delivered', $totals['delivered'], null, 'good', null, 'Weekly delivery')
            ->card('Commitments missed', $totals['missed'], null, $totals['missed'] > 0 ? 'warn' : 'good', null, 'Weekly delivery')
            ->card('Commitments carried over', $totals['carried'], null, $totals['carried'] > 0 ? 'warn' : 'good', null, 'Weekly delivery');

        $points = [
            [
                'key' => 'selected',
                'label' => $this->rangeLabel($current, 'Selected period'),
                'planned' => $totals['planned'],
                'delivered' => $totals['delivered'],
            ],
        ];

        if ($before !== null) {
            $points[] = [
                'key' => 'previous',
                'label' => $this->rangeLabel($previous, 'Previous period'),
                'planned' => $before['planned'],
                'delivered' => $before['delivered'],
            ];
        }

        $result->groupedChart('Weekly commitment delivery by period', $points, ['Planned', 'Delivered']);

        $overlap = fn(Builder $builder, array $range): Builder => $builder
            ->where('weekly_plans.period_start', '<=', $range[1]->toDateString())
            ->where('weekly_plans.period_end', '>=', $range[0]->toDateString());
        $grouped = $overlap($queries->commitments(), $current)
            ->select('weekly_plans.organizational_unit_id', 'weekly_commitments.assignee_user_id')
            ->selectRaw('count(*) as planned')
            ->selectRaw('sum(case when weekly_commitments.status in (' . $deliveredStatuses . ') then 1 else 0 end) as delivered')
            ->selectRaw('sum(case when weekly_commitments.status in (' . $missedStatuses . ') then 1 else 0 end) as missed')
            ->selectRaw('sum(case when weekly_commitments.status in (' . $carriedStatuses . ') then 1 else 0 end) as carried')
            ->groupBy('weekly_plans.organizational_unit_id', 'weekly_commitments.assignee_user_id')
            ->orderBy('weekly_plans.organizational_unit_id')
            ->get();
        $people = Support::userNames($grouped->pluck('assignee_user_id'));
        $units = Support::unitNames($grouped->pluck('organizational_unit_id'));
        $rows = $grouped->map(function ($row) use ($people, $units): array {
            $planned = (int) $row->planned;
            $delivered = (int) $row->delivered;

            return [
                'employee' => $people[(int) $row->assignee_user_id] ?? 'Unassigned',
                'department' => $units[(int) $row->organizational_unit_id] ?? '—',
                'planned' => $planned,
                'delivered' => $delivered,
                'missed' => (int) $row->missed,
                'carried' => (int) $row->carried,
                'delivery_rate' => $planned > 0 ? Support::pct($delivered, $planned) : '—',
            ];
        })->all();
        $result->section('Weekly commitment performance', [
            'employee' => 'Employee',
            'department' => 'Department',
            'planned' => 'Planned',
            'delivered' => 'Delivered',
            'missed' => 'Missed',
            'carried' => 'Carried over',
            'delivery_rate' => 'Delivery rate',
        ], $rows, 'Commitments in weekly plans whose date range overlaps the selected reporting period.');

        $unitRows = $overlap($queries->commitments(), $current)
            ->select('weekly_plans.organizational_unit_id')
            ->selectRaw('count(*) as planned')
            ->selectRaw('sum(case when weekly_commitments.status in (' . $deliveredStatuses . ') then 1 else 0 end) as delivered')
            ->groupBy('weekly_plans.organizational_unit_id')
            ->get();

        foreach ($unitRows as $row) {
            if ($row->organizational_unit_id === null) {
                continue;
            }

            $unitMetrics[(int) $row->organizational_unit_id] = [
                ...($unitMetrics[(int) $row->organizational_unit_id] ?? []),
                'commitments_planned' => (int) $row->planned,
                'commitments_delivered' => (int) $row->delivered,
            ];
        }

        if ($totals['missed'] > 0) {
            $insights[] = ['observation' => 'Some weekly commitments were marked missed.', 'evidence' => $totals['missed'] . ' commitments were missed during the selected period.'];
        }
    }

    /**
     * @param  array{0: ?CarbonImmutable, 1: ?CarbonImmutable}|null  $current
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $previous
     */
    private function addCrm(
        ReportResult $result,
        ReportQueries $queries,
        ReportContext $ctx,
        ?array $current,
        ?array $previous,
    ): void {
        $user = $ctx->user;
        $won = $lost = 0;
        $wonBefore = $lostBefore = null;

        if ($user->can('crm_leads.view')) {
            $leads = $this->countInRange($queries->leads(), 'leads.created_at', $current, true);
            $leadsBefore = $previous === null ? null : $this->countInRange($queries->leads(), 'leads.created_at', $previous, true);
            $result->card('New leads', $leads, 'Created during the selected period', 'neutral', $this->comparison($leads, $leadsBefore), 'CRM and sales');
        }

        if (!$user->can('crm_opportunities.view')) {
            return;
        }

        $opportunities = $queries->opportunities();
        $wonQuery = (clone $opportunities)->whereNotNull('opportunities.won_at');
        $lostQuery = (clone $opportunities)->whereNotNull('opportunities.lost_at');
        $won = $this->countInRange($wonQuery, 'opportunities.won_at', $current, true);
        $lost = $this->countInRange($lostQuery, 'opportunities.lost_at', $current, true);
        $wonBefore = $previous === null ? null : $this->countInRange(clone $wonQuery, 'opportunities.won_at', $previous, true);
        $lostBefore = $previous === null ? null : $this->countInRange(clone $lostQuery, 'opportunities.lost_at', $previous, true);
        $wonRevenue = $this->opportunityAmounts(clone $wonQuery, 'opportunities.won_at', $current);
        $winTotal = $won + $lost;
        $winRate = $winTotal > 0 ? $won / $winTotal * 100 : null;
        $previousTotal = ($wonBefore ?? 0) + ($lostBefore ?? 0);
        $previousWinRate = $previousTotal > 0 ? ($wonBefore ?? 0) / $previousTotal * 100 : null;

        $openByCurrency = (clone $opportunities)
            ->leftJoin('pipeline_stages', 'pipeline_stages.id', '=', 'opportunities.pipeline_stage_id')
            ->whereNull('opportunities.won_at')
            ->whereNull('opportunities.lost_at')
            ->selectRaw(
                'opportunities.currency as currency, count(*) as c, sum(opportunities.estimated_amount) as amount, '
                . 'sum(opportunities.estimated_amount * coalesce(pipeline_stages.win_probability, 0) / 100) as weighted',
            )
            ->groupBy('opportunities.currency')
            ->orderBy('opportunities.currency')
            ->get();
        $openCount = (int) $openByCurrency->sum('c');
        $openAmount = $this->currencySummary($openByCurrency, 'amount');
        $weightedAmount = $this->currencySummary($openByCurrency, 'weighted');

        $result
            ->card('Deals won', $won, 'Won during the selected period', 'good', $this->comparison($won, $wonBefore), 'Executive summary')
            ->card('Open pipeline', $openAmount ?: '—', $openCount . ' open opportunities', 'neutral', null, 'Executive summary')
            ->card('Deals lost', $lost, null, $lost > 0 ? 'warn' : 'good', $this->comparison($lost, $lostBefore, true), 'CRM and sales')
            ->card(
                'Opportunity win rate',
                $winRate === null ? '—' : Support::pct($won, $winTotal),
                $won . ' won of ' . $winTotal . ' opportunities closed during the period',
                'neutral',
                $winRate === null ? null : $this->comparison($winRate, $previousWinRate, false, true),
                'CRM and sales',
            )
            ->card('Won revenue', $this->currencySummary($wonRevenue, 'amount') ?: '—', 'Grouped by currency; currencies are not combined', 'good', null, 'CRM and sales')
            ->card('Weighted open forecast', $weightedAmount ?: '—', 'Estimated value weighted by configured pipeline-stage probabilities', 'neutral', null, 'CRM and sales');

        $points = [
            ['key' => 'selected-won', 'label' => $this->rangeLabel($current, 'Selected period') . ' · won', 'value' => $won],
            ['key' => 'selected-lost', 'label' => $this->rangeLabel($current, 'Selected period') . ' · lost', 'value' => $lost],
        ];

        if ($previous !== null) {
            $points[] = ['key' => 'previous-won', 'label' => $this->rangeLabel($previous, 'Previous period') . ' · won', 'value' => $wonBefore ?? 0];
            $points[] = ['key' => 'previous-lost', 'label' => $this->rangeLabel($previous, 'Previous period') . ' · lost', 'value' => $lostBefore ?? 0];
        }

        $result->chart('CRM opportunities closed by period', $points, 'column');

        [$wonCondition, $wonBindings] = $this->rangeCondition('opportunities.won_at', $current, true);
        [$lostCondition, $lostBindings] = $this->rangeCondition('opportunities.lost_at', $current, true);
        $representatives = [];

        if ($user->can('crm_leads.view')) {
            $leadRows = $this->inRange($queries->leads(), 'leads.created_at', $current, true)
                ->selectRaw('coalesce(leads.assigned_to_id, leads.owner_id) as representative_id, count(*) as leads')
                ->groupBy('representative_id')
                ->get();

            foreach ($leadRows as $row) {
                $representatives[(int) $row->representative_id]['leads'] = (int) $row->leads;
            }
        }

        $opportunityRows = $queries->opportunities()
            ->where(fn(Builder $query) => $query
                ->whereRaw($wonCondition, $wonBindings)
                ->orWhereRaw($lostCondition, $lostBindings)
                ->orWhere(fn(Builder $open) => $open->whereNull('opportunities.won_at')->whereNull('opportunities.lost_at')))
            ->selectRaw(
                'coalesce(opportunities.assigned_to_id, opportunities.owner_id) as representative_id, opportunities.currency as currency, '
                . 'sum(case when ' . $wonCondition . ' then 1 else 0 end) as won, '
                . 'sum(case when ' . $lostCondition . ' then 1 else 0 end) as lost, '
                . 'sum(case when ' . $wonCondition . ' then opportunities.estimated_amount else 0 end) as won_revenue, '
                . 'sum(case when opportunities.won_at is null and opportunities.lost_at is null then opportunities.estimated_amount else 0 end) as open_pipeline',
                [...$wonBindings, ...$lostBindings, ...$wonBindings],
            )
            ->groupBy('representative_id', 'opportunities.currency')
            ->get();

        foreach ($opportunityRows as $row) {
            $id = (int) $row->representative_id;
            $representatives[$id]['won'] = ($representatives[$id]['won'] ?? 0) + (int) $row->won;
            $representatives[$id]['lost'] = ($representatives[$id]['lost'] ?? 0) + (int) $row->lost;

            if ((float) $row->won_revenue !== 0.0) {
                $representatives[$id]['won_revenue'][$row->currency] = (float) $row->won_revenue;
            }

            if ((float) $row->open_pipeline !== 0.0) {
                $representatives[$id]['open_pipeline'][$row->currency] = (float) $row->open_pipeline;
            }
        }

        $representativeNames = Support::userNames(array_keys($representatives));
        $representativeRows = [];

        foreach ($representatives as $id => $stats) {
            $formatCurrencies = fn(array $amounts): string => collect($amounts)
                ->map(fn(float $amount, string $currency) => Support::money($amount) . ' ' . $currency)
                ->implode(', ');
            $representativeRows[] = [
                'representative' => $representativeNames[$id] ?? 'User #' . $id,
                'new_leads' => (int) ($stats['leads'] ?? 0),
                'opportunities_closed' => (int) ($stats['won'] ?? 0) + (int) ($stats['lost'] ?? 0),
                'won' => (int) ($stats['won'] ?? 0),
                'lost' => (int) ($stats['lost'] ?? 0),
                'won_revenue' => $formatCurrencies($stats['won_revenue'] ?? []) ?: '—',
                'open_pipeline' => $formatCurrencies($stats['open_pipeline'] ?? []) ?: '—',
            ];
        }

        usort($representativeRows, fn(array $left, array $right): int => strcasecmp($left['representative'], $right['representative']));
        $result->section('CRM performance by representative', [
            'representative' => 'Sales representative',
            'new_leads' => 'New leads',
            'opportunities_closed' => 'Opportunities closed',
            'won' => 'Won deals',
            'lost' => 'Lost deals',
            'won_revenue' => 'Won revenue',
            'open_pipeline' => 'Open pipeline',
        ], $representativeRows, 'Lead counts use creation dates; deal outcomes use their won/lost dates. Currency totals are kept separate.');

        if ($wonBefore !== null && $won < $wonBefore) {
            $result->note('Management insight: won deals decreased from ' . $wonBefore . ' in the previous period to ' . $won . ' in the selected period.');
        }
    }

    /**
     * @param  array{0: ?CarbonImmutable, 1: ?CarbonImmutable}|null  $current
     * @param  array<int, array<string, int>>  $unitMetrics
     */
    private function addPeople(
        ReportResult $result,
        ReportQueries $queries,
        ReportContext $ctx,
        ?array $current,
        array &$unitMetrics,
    ): void {
        $employees = $queries->employees();
        $active = (clone $employees)->where('employee_profiles.employment_status', 'active')->count();
        $joined = $this->countInRange(clone $employees, 'employee_profiles.start_date', $current);
        $left = $this->countInRange(clone $employees, 'employee_profiles.end_date', $current);
        $result
            ->card('Active headcount', $active, $joined . ' joined and ' . $left . ' left during the selected period', 'neutral', null, 'People')
            ->card('New joiners', $joined, 'Employee start dates in the selected period', 'good', null, 'People')
            ->card('Employees leaving', $left, 'Employee end dates in the selected period', $left > 0 ? 'warn' : 'neutral', null, 'People');

        if ($ctx->user->can('attendance.view')) {
            $attendance = $this->inRange($queries->attendance(), 'attendance_records.work_date', $current)
                ->selectRaw('attendance_records.status as status, count(*) as c')
                ->groupBy('attendance_records.status')
                ->orderBy('attendance_records.status')
                ->get();
            $attendanceCount = (int) $attendance->sum('c');
            $result->card('Attendance records', $attendanceCount, 'Recorded entries in the selected period; unrecorded workdays are not inferred', 'neutral', null, 'People');
            $result->section('Attendance status', ['status' => 'Status', 'count' => 'Recorded days'], $attendance->map(fn($row) => [
                'status' => Support::statusLabel('attendance', (string) $row->status),
                'count' => (int) $row->c,
            ])->all(), 'Counts only recorded attendance entries.');
        }

        if ($ctx->user->can('leave.view')) {
            $leave = $queries->leave();
            if ($current !== null) {
                $leave->where('leave_requests.start_date', '<=', $current[1]->toDateString())
                    ->where('leave_requests.end_date', '>=', $current[0]->toDateString());
            }

            $pendingLeave = (clone $leave)->where('leave_requests.status', 'pending')->count();
            $approvedLeave = (clone $leave)->where('leave_requests.status', 'approved')->count();
            $result
                ->card('Pending leave requests', $pendingLeave, 'Requests overlapping the selected period', $pendingLeave > 0 ? 'warn' : 'good', null, 'People')
                ->card('Approved leave requests', $approvedLeave, 'Requests overlapping the selected period', 'neutral', null, 'People');
        }

        $unitRows = (clone $employees)
            ->where('employee_profiles.employment_status', 'active')
            ->select('employee_profiles.organizational_unit_id')
            ->selectRaw('count(*) as active')
            ->groupBy('employee_profiles.organizational_unit_id')
            ->get();

        foreach ($unitRows as $row) {
            if ($row->organizational_unit_id === null) {
                continue;
            }

            $unitMetrics[(int) $row->organizational_unit_id] = [
                ...($unitMetrics[(int) $row->organizational_unit_id] ?? []),
                'active_employees' => (int) $row->active,
            ];
        }
    }

    /**
     * @param  array<int, array<string, int>>  $unitMetrics
     */
    private function addDepartmentComparison(ReportResult $result, array $unitMetrics, bool $canViewUnits): void
    {
        if (!$canViewUnits || $unitMetrics === []) {
            return;
        }

        $units = Support::unitNames(array_keys($unitMetrics));
        $keys = [
            'active_projects' => 'Active projects',
            'completed_projects' => 'Projects completed',
            'at_risk_projects' => 'Projects at risk',
            'tasks_created' => 'Tasks created',
            'tasks_completed' => 'Tasks completed',
            'overdue_tasks' => 'Overdue tasks',
            'tickets_opened' => 'Tickets opened',
            'open_tickets' => 'Open tickets',
            'commitments_planned' => 'Commitments planned',
            'commitments_delivered' => 'Commitments delivered',
            'active_employees' => 'Active employees',
        ];
        $columns = ['department' => 'Department'];

        foreach ($keys as $key => $label) {
            if (collect($unitMetrics)->contains(fn(array $metrics) => array_key_exists($key, $metrics))) {
                $columns[$key] = $label;
            }
        }

        $rows = [];
        foreach ($unitMetrics as $id => $metrics) {
            $rows[] = ['department' => $units[$id] ?? '—', ...$metrics];
        }

        usort($rows, fn(array $left, array $right): int => strcasecmp((string) $left['department'], (string) $right['department']));
        $result->section('Department performance comparison', $columns, $rows, 'Each figure is limited to records the current user may access. Departments with no visible records are not listed.');
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     * @return array{planned: int, delivered: int, missed: int, carried: int}
     */
    private function commitmentTotals(ReportQueries $queries, array $range, string $delivered, string $missed, string $carried): array
    {
        $row = $queries->commitments()
            ->where('weekly_plans.period_start', '<=', $range[1]->toDateString())
            ->where('weekly_plans.period_end', '>=', $range[0]->toDateString())
            ->selectRaw('count(*) as planned')
            ->selectRaw('sum(case when weekly_commitments.status in (' . $delivered . ') then 1 else 0 end) as delivered')
            ->selectRaw('sum(case when weekly_commitments.status in (' . $missed . ') then 1 else 0 end) as missed')
            ->selectRaw('sum(case when weekly_commitments.status in (' . $carried . ') then 1 else 0 end) as carried')
            ->first();

        return [
            'planned' => (int) ($row->planned ?? 0),
            'delivered' => (int) ($row->delivered ?? 0),
            'missed' => (int) ($row->missed ?? 0),
            'carried' => (int) ($row->carried ?? 0),
        ];
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $range
     */
    private function onTimeProjectRate(Builder $query, array $range): ?float
    {
        $total = $this->countInRange(clone $query, 'projects.actual_end_date', $range);
        if ($total === 0) {
            return null;
        }

        $onTime = $this->countInRange(
            (clone $query)->whereColumn('projects.actual_end_date', '<=', 'projects.planned_end_date'),
            'projects.actual_end_date',
            $range,
        );

        return $onTime / $total * 100;
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $range
     * @return array{0: int, 1: int}
     */
    private function taskOnTimeCounts(Builder $query, ?array $range): array
    {
        $finishedQuery = $this->inRange(clone $query, 'tasks.completed_at', $range, true)
            ->whereNotNull('tasks.due_date');
        $finished = $finishedQuery->count();
        $onTime = $this->inRange(
            (clone $query)->whereNotNull('tasks.due_date')->whereRaw('DATE(tasks.completed_at) <= tasks.due_date'),
            'tasks.completed_at',
            $range,
            true,
        )->count();

        return [$onTime, $finished];
    }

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
        $previousLabel = $percentagePoints ? round($previous) . '%' : $previous;

        return [
            'previous' => $previousLabel,
            'difference' => $differenceLabel,
            'percentChange' => $percentChange,
            'direction' => $direction,
            'tone' => $tone,
        ];
    }

    /**
     * @param  array{0: ?CarbonImmutable, 1: ?CarbonImmutable}|null  $range
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private function comparisonPeriod(ReportContext $ctx): ?array
    {
        if (!$ctx->hasPeriod()) {
            return null;
        }

        if ($ctx->from->day === 1 && $ctx->to->day === $ctx->to->daysInMonth) {
            $end = $ctx->from->subDay();

            return [$end->startOfMonth(), $end];
        }

        return $ctx->previousPeriod();
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $range
     */
    private function countInRange(Builder $query, string $column, ?array $range, bool $timestamp = false): int
    {
        return $this->inRange($query, $column, $range, $timestamp)->count();
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $range
     */
    private function inRange(Builder $query, string $column, ?array $range, bool $timestamp = false): Builder
    {
        if ($range === null) {
            return $query->whereNotNull($column);
        }

        $from = $timestamp ? $range[0]->format('Y-m-d') . ' 00:00:00' : $range[0]->toDateString();
        $to = $timestamp ? $range[1]->format('Y-m-d') . ' 23:59:59' : $range[1]->toDateString();

        return $query->where($column, '>=', $from)->where($column, '<=', $to);
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $range
     * @return array{0: string, 1: list<string>}
     */
    private function rangeCondition(string $column, ?array $range, bool $timestamp = false): array
    {
        if ($range === null) {
            return [$column . ' is not null', []];
        }

        $from = $timestamp ? $range[0]->format('Y-m-d') . ' 00:00:00' : $range[0]->toDateString();
        $to = $timestamp ? $range[1]->format('Y-m-d') . ' 23:59:59' : $range[1]->toDateString();

        return [$column . ' >= ? and ' . $column . ' <= ?', [$from, $to]];
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $range
     */
    private function rangeLabel(?array $range, string $fallback): string
    {
        return $range === null ? $fallback : $range[0]->format('j M') . ' – ' . $range[1]->format('j M Y');
    }

    /** @return Collection<int, object> */
    private function opportunityAmounts(Builder $query, string $dateColumn, ?array $range): Collection
    {
        return $this->inRange($query, $dateColumn, $range, true)
            ->selectRaw('opportunities.currency as currency, sum(opportunities.estimated_amount) as amount')
            ->groupBy('opportunities.currency')
            ->orderBy('opportunities.currency')
            ->get();
    }

    /** @param  Collection<int, object>  $amounts */
    private function currencySummary(Collection $amounts, string $column): string
    {
        return $amounts
            ->map(fn($row) => Support::money($row->{$column} ?? 0) . ' ' . $row->currency)
            ->implode(', ');
    }
}
