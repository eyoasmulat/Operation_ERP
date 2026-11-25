<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ProjectMilestoneReport extends Report
{
    private const ORDER = [
        'Overdue' => 0,
        'Due soon' => 1,
        'Upcoming' => 2,
        'No date' => 3,
        'Completed late' => 4,
        'Completed on time' => 5,
        'Cancelled' => 6,
    ];

    public function key(): string
    {
        return 'project-milestones';
    }

    public function title(): string
    {
        return 'Project milestone report';
    }

    public function description(): string
    {
        return 'Every milestone with its due date, outcome, linked deliverables and tasks: what is late, what is coming, what finished on time.';
    }

    public function group(): string
    {
        return 'Delivery';
    }

    public function requires(): array
    {
        return ['projects.view'];
    }

    public function defaultPreset(): string
    {
        return 'all';
    }

    /**
     * Supported report filters.
     *
     * @return list<string>
     */
    public function filters(): array
    {
        return [
            'period',
            'unit',
            'project',
            'user',
            'project_status',
            'milestone_status',
            'milestone_outcome',
        ];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $today = $ctx->todayDate();
        $soon = $ctx->today->addDays((int) config('reports.due_soon_days', 7))->toDateString();
        $highRiskThreshold = (int) config('reports.risk.high_score', 15);
        $closedRiskStatuses = Support::riskClosed();
        $hasPeriod = $ctx->hasPeriod();
        $from = $ctx->fromDate() ?? $today;
        $to = $ctx->toDate() ?? $today;

        $milestonesQuery = $q->milestones()
            ->join('projects', 'projects.id', '=', 'project_milestones.project_id');

        if ($hasPeriod) {
            $milestonesQuery->where(function ($w) use ($ctx, $from, $to): void {
                $w->whereBetween('project_milestones.due_date', [$from, $to])
                    ->orWhere(function ($comp) use ($ctx): void {
                        $comp->whereNotNull('project_milestones.completed_at')
                            ->where('project_milestones.completed_at', '>=', $ctx->fromTs())
                            ->where('project_milestones.completed_at', '<=', $ctx->toTs());
                    });
            });
        }

        if ($ctx->projectStatus !== null) {
            $milestonesQuery->where('projects.status', $ctx->projectStatus);
        }

        if ($ctx->milestoneStatus !== null) {
            $milestonesQuery->where('project_milestones.status', $ctx->milestoneStatus);
        }

        $rows = $milestonesQuery
            ->select(
                'project_milestones.id',
                'project_milestones.title',
                'project_milestones.status',
                'project_milestones.due_date',
                'project_milestones.completed_at',
                'project_milestones.sort_order',
                'project_milestones.progress_weight',
                'project_milestones.created_at',
                'projects.id as project_id',
                'projects.project_number',
                'projects.name as project_name',
                'projects.owner_user_id',
                'projects.lead_user_id',
                'projects.priority as project_priority',
                'projects.start_date as project_start_date',
                'projects.planned_end_date as project_planned_end_date',
                'projects.original_planned_end_date as project_original_planned_end_date',
                'projects.status as project_status'
            )
            ->orderBy('project_milestones.due_date')
            ->limit($ctx->limit + 1)
            ->get();

        $truncated = $rows->count() > $ctx->limit;
        $rows = $rows->take($ctx->limit);
        $ids = $rows->pluck('id')->map(fn($id) => (int) $id)->all();
        $projectIds = $rows->pluck('project_id')->unique()->map(fn($id) => (int) $id)->all();

        // 1. Deliverables summary per milestone
        $deliverables = $ids === [] ? collect() : $q->deliverables()
            ->whereIn('project_deliverables.milestone_id', $ids)
            ->selectRaw(
                'project_deliverables.milestone_id as milestone_id, count(*) as total, '
                . 'sum(case when project_deliverables.status in (' . Support::in(Support::deliverableDone()) . ') then 1 else 0 end) as done'
            )
            ->groupBy('project_deliverables.milestone_id')
            ->get()
            ->keyBy(fn($row) => (int) $row->milestone_id);

        // Detailed deliverables for task & deliverable section and delay analysis
        $allDeliverables = $ids === [] ? collect() : $q->deliverables()
            ->whereIn('project_deliverables.milestone_id', $ids)
            ->select(
                'project_deliverables.id',
                'project_deliverables.milestone_id',
                'project_deliverables.project_id',
                'project_deliverables.title',
                'project_deliverables.due_date',
                'project_deliverables.status',
                'project_deliverables.accepted_at',
                'project_deliverables.accepted_by'
            )
            ->orderBy('project_deliverables.due_date')
            ->get();

        // 2. Tasks summary per milestone
        $tasks = $ids === [] || !$ctx->user->can('tasks.view') ? collect() : $q->tasks()
            ->whereIn('tasks.milestone_id', $ids)
            ->where('tasks.status', '<>', 'cancelled')
            ->selectRaw("tasks.milestone_id as milestone_id, count(*) as total, sum(case when tasks.status = 'completed' then 1 else 0 end) as done")
            ->groupBy('tasks.milestone_id')
            ->get()
            ->keyBy(fn($row) => (int) $row->milestone_id);

        // Detailed tasks for task & deliverable section and delay analysis
        $allTasks = $ids === [] || !$ctx->user->can('tasks.view') ? collect() : $q->tasks()
            ->whereIn('tasks.milestone_id', $ids)
            ->select(
                'tasks.id',
                'tasks.task_number',
                'tasks.milestone_id',
                'tasks.project_id',
                'tasks.title',
                'tasks.assignee_user_id',
                'tasks.due_date',
                'tasks.completed_at',
                'tasks.status',
                'tasks.priority',
                'tasks.delay_reason'
            )
            ->orderBy('tasks.due_date')
            ->get();

        // 3. Project Risks
        $risks = $projectIds === [] ? collect() : $q->risks()
            ->whereIn('project_risks.project_id', $projectIds)
            ->select(
                'project_risks.id',
                'project_risks.project_id',
                'project_risks.title',
                'project_risks.probability',
                'project_risks.impact',
                'project_risks.status',
                'project_risks.target_resolution_date',
                'project_risks.closed_at'
            )
            ->get();

        // 4. Project Scope Changes
        $scopeChanges = $projectIds === [] ? collect() : $q->scopeChanges()
            ->whereIn('project_scope_changes.project_id', $projectIds)
            ->select(
                'project_scope_changes.id',
                'project_scope_changes.project_id',
                'project_scope_changes.title',
                'project_scope_changes.status',
                'project_scope_changes.schedule_impact'
            )
            ->get();

        // 5. Project Dependencies
        $projectDeps = $projectIds === [] ? collect() : DB::table('project_dependencies')
            ->whereIn('project_dependencies.project_id', $projectIds)
            ->join('projects as pred', 'pred.id', '=', 'project_dependencies.depends_on_project_id')
            ->select(
                'project_dependencies.project_id',
                'project_dependencies.depends_on_project_id',
                'project_dependencies.note',
                'pred.name as pred_name',
                'pred.project_number as pred_number',
                'pred.planned_end_date as pred_due',
                'pred.actual_end_date as pred_completed'
            )
            ->get()
            ->groupBy('project_id');

        // Collect all user IDs for naming
        $userIds = $rows->map(fn($m) => (int) ($m->lead_user_id ?: $m->owner_user_id))
            ->merge($allTasks->pluck('assignee_user_id')->filter())
            ->merge($allDeliverables->pluck('accepted_by')->filter())
            ->unique()
            ->values();
        $people = Support::userNames($userIds);

        // Precompute project risk summaries
        $projectRiskMap = [];
        foreach ($risks as $risk) {
            $pid = (int) $risk->project_id;
            if (!isset($projectRiskMap[$pid])) {
                $projectRiskMap[$pid] = ['open' => 0, 'high' => 0, 'overdue_mitigations' => 0];
            }
            $isClosed = in_array($risk->status, $closedRiskStatuses, true);
            if (!$isClosed) {
                $projectRiskMap[$pid]['open']++;
                $score = ((int) $risk->probability) * ((int) $risk->impact);
                if ($score >= $highRiskThreshold) {
                    $projectRiskMap[$pid]['high']++;
                }
                if ($risk->target_resolution_date !== null && $risk->target_resolution_date < $today) {
                    $projectRiskMap[$pid]['overdue_mitigations']++;
                }
            }
        }

        // Precompute project scope change summaries
        $projectScopeMap = [];
        foreach ($scopeChanges as $sc) {
            $pid = (int) $sc->project_id;
            if (!isset($projectScopeMap[$pid])) {
                $projectScopeMap[$pid] = ['approved' => 0, 'pending' => 0, 'schedule_impact_count' => 0];
            }
            if ($sc->status === 'approved') {
                $projectScopeMap[$pid]['approved']++;
                if (!empty($sc->schedule_impact) && $sc->schedule_impact !== '0') {
                    $projectScopeMap[$pid]['schedule_impact_count']++;
                }
            } elseif ($sc->status === 'pending') {
                $projectScopeMap[$pid]['pending']++;
            }
        }

        // Group milestones by project for sequence/dependency and accountability
        $milestonesByProject = $rows->groupBy('project_id');

        $counts = array_fill_keys(array_keys(self::ORDER), 0);
        $statusCounts = ['pending' => 0, 'in_progress' => 0, 'completed' => 0, 'blocked' => 0, 'cancelled' => 0];
        $out = [];
        $milestoneMap = [];
        $delayedMilestones = [];
        $sumDelayDays = 0;
        $totalDelayedCount = 0;
        $withoutTasksCount = 0;
        $withoutDeliverablesCount = 0;

        $projectsWithOverdue = [];
        $projectsWithUpcoming = [];
        $projectsWithCompleted = [];
        $projectsAtRisk = [];

        // Outcome mapping for filtering
        $outcomeFilterMap = [
            'overdue' => 'Overdue',
            'due_soon' => 'Due soon',
            'upcoming' => 'Upcoming',
            'completed_on_time' => 'Completed on time',
            'completed_late' => 'Completed late',
            'cancelled' => 'Cancelled',
            'no_date' => 'No date',
        ];

        foreach ($rows as $m) {
            $class = match (true) {
                $m->status === 'cancelled' => 'Cancelled',
                $m->status === 'completed' => $m->due_date !== null && $m->completed_at !== null && substr($m->completed_at, 0, 10) > substr($m->due_date, 0, 10)
                    ? 'Completed late' : 'Completed on time',
                $m->due_date === null => 'No date',
                $m->due_date < $today => 'Overdue',
                $m->due_date <= $soon => 'Due soon',
                default => 'Upcoming',
            };

            // Apply optional milestone_outcome filter if provided
            if ($ctx->milestoneOutcome !== null) {
                $expectedClass = $outcomeFilterMap[$ctx->milestoneOutcome] ?? null;
                if ($expectedClass !== null && $class !== $expectedClass) {
                    continue;
                }
            }

            $counts[$class]++;
            $normalizedStatus = isset($statusCounts[$m->status]) ? $m->status : 'pending';
            $statusCounts[$normalizedStatus]++;
            $milestoneMap[(int) $m->id] = $m;

            $d = $deliverables->get((int) $m->id);
            $t = $tasks->get((int) $m->id);

            if (($t?->total ?? 0) === 0) {
                $withoutTasksCount++;
            }
            if (($d?->total ?? 0) === 0) {
                $withoutDeliverablesCount++;
            }

            $days = match ($class) {
                'Overdue' => Support::days($m->due_date, $today),
                'Completed late' => Support::days($m->due_date, $m->completed_at),
                'Due soon', 'Upcoming' => Support::days($today, $m->due_date),
                default => null,
            };

            $delayDays = match ($class) {
                'Overdue', 'Completed late' => $days ?? 0,
                default => 0,
            };

            if ($delayDays > 0) {
                $sumDelayDays += $delayDays;
                $totalDelayedCount++;
                $delayedMilestones[] = [
                    'milestone' => $m,
                    'delay_days' => $delayDays,
                    'class' => $class,
                ];
            }

            // Project tracking
            $pid = (int) $m->project_id;
            if ($class === 'Overdue') {
                $projectsWithOverdue[$pid] = true;
                $projectsAtRisk[$pid] = true;
            }
            if (in_array($class, ['Upcoming', 'Due soon'], true)) {
                $projectsWithUpcoming[$pid] = true;
            }
            if (in_array($class, ['Completed on time', 'Completed late'], true)) {
                $projectsWithCompleted[$pid] = true;
            }
            $pRisk = $projectRiskMap[$pid] ?? null;
            if ($pRisk && ($pRisk['high'] > 0 || $pRisk['overdue_mitigations'] > 0)) {
                $projectsAtRisk[$pid] = true;
            }

            // Progress estimation
            $totalItems = ($d ? (int) $d->total : 0) + ($t ? (int) $t->total : 0);
            $doneItems = ($d ? (int) $d->done : 0) + ($t ? (int) $t->done : 0);
            $progressPct = match (true) {
                $m->status === 'completed' => '100%',
                $totalItems > 0 => Support::pct($doneItems, $totalItems),
                $m->status === 'in_progress' => '50%',
                default => '0%',
            };

            // Risk status
            $riskLabel = match (true) {
                ($pRisk['high'] ?? 0) > 0 => 'High Risk',
                ($pRisk['open'] ?? 0) > 0 => 'Moderate Risk',
                default => 'Low Risk',
            };

            // Dependency status
            $hasProjDep = isset($projectDeps[$pid]) && $projectDeps[$pid]->isNotEmpty();
            $depLabel = $hasProjDep ? 'External Dependency' : 'Standard Path';

            $out[] = [
                '_order' => self::ORDER[$class] ?? 99,
                'project' => Support::link($m->project_number . ' · ' . $m->project_name, '/projects/' . $m->project_id),
                'title' => $m->title,
                'lead' => $people[(int) ($m->lead_user_id ?: $m->owner_user_id)] ?? '—',
                'due' => Support::date($m->due_date),
                'status' => Support::humanize($m->status),
                'outcome' => $class,
                'completed' => Support::date($m->completed_at),
                'days' => $days === null ? '—' : match ($class) {
                    'Overdue', 'Completed late' => $days . ' late',
                    default => 'in ' . $days,
                },
                'deliverables' => $d ? ((int) $d->done) . ' / ' . ((int) $d->total) : '—',
                'tasks' => $t ? ((int) $t->done) . ' / ' . ((int) $t->total) : '—',
                'priority' => Support::humanize($m->project_priority ?? 'medium'),
                'progress' => $progressPct,
                'delay_days' => $delayDays > 0 ? $delayDays . ' days' : '0',
                'risk_status' => $riskLabel,
                'dependency_status' => $depLabel,
            ];
        }

        usort($out, fn(array $a, array $b) => $a['_order'] <=> $b['_order']);
        $out = array_map(function (array $row): array {
            unset($row['_order']);

            return $row;
        }, $out);

        $finished = $counts['Completed late'] + $counts['Completed on time'];
        $totalMilestones = count($out);
        $avgMilestoneDelay = $totalDelayedCount > 0 ? round($sumDelayDays / $totalDelayedCount, 1) : 0;
        $onTimeCompletionRate = $finished > 0 ? round(($counts['Completed on time'] / $finished) * 100) : 0;
        $milestoneCompletionRate = $totalMilestones > 0 ? round(($finished / $totalMilestones) * 100) : 0;

        $r = ReportResult::make()->skipSectionCharts();

        // 1. Preserve Existing KPI Cards (Group: Milestone Overview)
        $r->card('Milestones', $totalMilestones, null, 'neutral', null, 'Milestone Overview')
            ->card('Overdue', $counts['Overdue'], null, $counts['Overdue'] > 0 ? 'bad' : 'good', null, 'Milestone Overview')
            ->card('Due soon', $counts['Due soon'], 'Within ' . (int) config('reports.due_soon_days', 7) . ' days', $counts['Due soon'] > 0 ? 'warn' : 'neutral', null, 'Milestone Overview')
            ->card('Upcoming', $counts['Upcoming'], null, 'neutral', null, 'Milestone Overview')
            ->card('Completed on time', Support::pct($counts['Completed on time'], $finished), $counts['Completed on time'] . ' of ' . $finished, 'good', null, 'Milestone Overview')
            ->card('Completed late', $counts['Completed late'], null, $counts['Completed late'] > 0 ? 'warn' : 'good', null, 'Milestone Overview');

        // 2. Additional Milestone Progress KPI Cards
        $r->card('Milestones In Progress', $statusCounts['in_progress'], null, 'neutral', null, 'Milestone Progress')
            ->card('Pending Milestones', $statusCounts['pending'], null, 'neutral', null, 'Milestone Progress')
            ->card('Blocked Milestones', $statusCounts['blocked'], null, $statusCounts['blocked'] > 0 ? 'bad' : 'good', null, 'Milestone Progress')
            ->card('Milestone Completion Rate (%)', $milestoneCompletionRate . '%', $finished . ' of ' . $totalMilestones . ' completed', $milestoneCompletionRate >= 80 ? 'good' : ($milestoneCompletionRate >= 50 ? 'neutral' : 'warn'), null, 'Milestone Progress');

        // 3. Additional Milestone Performance KPI Cards
        $r->card('Average Milestone Delay (Days)', $avgMilestoneDelay . ' days', $totalDelayedCount . ' delayed milestones', $totalDelayedCount > 0 ? 'warn' : 'good', null, 'Milestone Performance')
            ->card('On-Time Completion Rate (%)', $onTimeCompletionRate . '%', $counts['Completed on time'] . ' of ' . $finished . ' on time', $onTimeCompletionRate >= 85 ? 'good' : 'warn', null, 'Milestone Performance')
            ->card('Delayed Milestones', $totalDelayedCount, $counts['Overdue'] . ' overdue, ' . $counts['Completed late'] . ' completed late', $totalDelayedCount > 0 ? 'warn' : 'good', null, 'Milestone Performance')
            ->card('Milestones Without Linked Tasks', $withoutTasksCount, null, $withoutTasksCount > 0 ? 'warn' : 'good', null, 'Milestone Performance')
            ->card('Milestones Without Deliverables', $withoutDeliverablesCount, null, $withoutDeliverablesCount > 0 ? 'warn' : 'good', null, 'Milestone Performance');

        // 4. Additional Project Accountability KPI Cards
        $r->card('Projects With Overdue Milestones', count($projectsWithOverdue), null, count($projectsWithOverdue) > 0 ? 'bad' : 'good', null, 'Project Accountability')
            ->card('Projects With Upcoming Milestones', count($projectsWithUpcoming), null, 'neutral', null, 'Project Accountability')
            ->card('Projects With Completed Milestones', count($projectsWithCompleted), null, 'good', null, 'Project Accountability')
            ->card('Projects At Risk', count($projectsAtRisk), null, count($projectsAtRisk) > 0 ? 'bad' : 'good', null, 'Project Accountability');

        // Charts
        // Chart A: Milestone Status Distribution
        $r->chart('Milestone Status Distribution', [
            ['label' => 'Pending', 'value' => $statusCounts['pending']],
            ['label' => 'In Progress', 'value' => $statusCounts['in_progress']],
            ['label' => 'Completed', 'value' => $statusCounts['completed']],
            ['label' => 'Blocked', 'value' => $statusCounts['blocked']],
            ['label' => 'Cancelled', 'value' => $statusCounts['cancelled']],
        ], 'donut');

        // Chart B: Monthly Milestone Completion Trend
        $monthlyData = [];
        $referenceMonths = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthKey = CarbonImmutable::parse($today)->subMonths($i)->format('Y-m');
            $referenceMonths[$monthKey] = [
                'planned' => 0,
                'completed' => 0,
                'on_time' => 0,
                'late' => 0,
            ];
        }

        foreach ($rows as $m) {
            if ($m->due_date !== null) {
                $dueMonth = substr($m->due_date, 0, 7);
                if (isset($referenceMonths[$dueMonth])) {
                    $referenceMonths[$dueMonth]['planned']++;
                }
            }
            if ($m->status === 'completed' && $m->completed_at !== null) {
                $compMonth = substr($m->completed_at, 0, 7);
                if (isset($referenceMonths[$compMonth])) {
                    $referenceMonths[$compMonth]['completed']++;
                    if ($m->due_date !== null && substr($m->completed_at, 0, 10) > substr($m->due_date, 0, 10)) {
                        $referenceMonths[$compMonth]['late']++;
                    } else {
                        $referenceMonths[$compMonth]['on_time']++;
                    }
                }
            }
        }

        $monthlyTrendRows = [];
        foreach ($referenceMonths as $month => $metrics) {
            $label = Carbon::createFromFormat('Y-m', $month)->format('M Y');
            $monthlyTrendRows[] = [
                'key' => $month,
                'label' => $label,
                'values' => $metrics,
            ];
        }

        $r->seriesChart('Monthly Milestone Completion Trend', $monthlyTrendRows, [
            ['key' => 'planned', 'label' => 'Planned', 'color' => '#64748b'],
            ['key' => 'completed', 'label' => 'Completed', 'color' => '#0057C6'],
            ['key' => 'on_time', 'label' => 'Completed On Time', 'color' => '#16a34a'],
            ['key' => 'late', 'label' => 'Completed Late', 'color' => '#eab308'],
        ]);

        // Chart C: Milestone Deadline Trend
        $due30 = 0;
        $upcoming30Plus = 0;
        $day30Date = $ctx->today->addDays(30)->toDateString();
        foreach ($rows as $m) {
            if (!in_array($m->status, Support::milestoneClosed(), true) && $m->due_date !== null) {
                if ($m->due_date > $soon && $m->due_date <= $day30Date) {
                    $due30++;
                } elseif ($m->due_date > $day30Date) {
                    $upcoming30Plus++;
                }
            }
        }

        $r->chart('Milestone Deadline Trend', [
            ['label' => 'Overdue', 'value' => $counts['Overdue']],
            ['label' => 'Due <= 7 Days', 'value' => $counts['Due soon']],
            ['label' => 'Due <= 30 Days', 'value' => $due30],
            ['label' => 'Upcoming (> 30 Days)', 'value' => $upcoming30Plus],
        ], 'column');

        // Chart D: Project Milestone Performance
        $projectMilestoneRows = [];
        $topProjects = $milestonesByProject->sortByDesc(fn($ms) => $ms->count())->take(6);
        foreach ($topProjects as $pid => $pMilestones) {
            $first = $pMilestones->first();
            $pCompleted = 0;
            $pOverdue = 0;
            $pPending = 0;

            foreach ($pMilestones as $pm) {
                if ($pm->status === 'completed') {
                    $pCompleted++;
                } elseif ($pm->due_date !== null && $pm->due_date < $today && !in_array($pm->status, Support::milestoneClosed(), true)) {
                    $pOverdue++;
                } else {
                    $pPending++;
                }
            }

            $projectMilestoneRows[] = [
                'key' => 'proj-' . $pid,
                'label' => $first ? ($first->project_number . ' · ' . mb_strimwidth($first->project_name, 0, 16, '...')) : 'Project ' . $pid,
                'values' => [
                    'completed' => $pCompleted,
                    'overdue' => $pOverdue,
                    'pending' => $pPending,
                ],
            ];
        }

        $r->seriesChart('Project Milestone Performance', $projectMilestoneRows, [
            ['key' => 'completed', 'label' => 'Completed', 'color' => '#16a34a'],
            ['key' => 'overdue', 'label' => 'Overdue', 'color' => '#dc2626'],
            ['key' => 'pending', 'label' => 'Pending / Open', 'color' => '#0284c7'],
        ]);

        // Section 0: Milestones (Preserves all 10 existing columns + enhances with optional columns)
        $r->section('Milestones', [
            'project' => 'Project',
            'title' => 'Milestone',
            'lead' => 'Project lead',
            'due' => 'Due',
            'status' => 'Status',
            'outcome' => 'Outcome',
            'completed' => 'Completed on',
            'days' => 'Timing',
            'deliverables' => 'Deliverables done',
            'tasks' => 'Tasks done',
            'priority' => 'Priority',
            'progress' => 'Progress (%)',
            'delay_days' => 'Delay days',
            'risk_status' => 'Risk status',
            'dependency_status' => 'Dependency status',
        ], $out, 'Overdue first, then due soon and upcoming, then finished milestones. Filter the period to narrow by due date.', $truncated);

        // Section 1: Milestone Task & Deliverable Performance
        $taskDeliverableRows = [];
        $milestoneProjectLookup = $rows->keyBy('id');

        foreach ($allTasks as $task) {
            $m = $milestoneProjectLookup->get((int) $task->milestone_id);
            $taskDelay = 0;
            if ($task->status === 'completed' && $task->completed_at !== null && $task->due_date !== null) {
                if (substr($task->completed_at, 0, 10) > substr($task->due_date, 0, 10)) {
                    $taskDelay = Support::days($task->due_date, $task->completed_at);
                }
            } elseif ($task->due_date !== null && $task->due_date < $today && $task->status !== 'completed') {
                $taskDelay = Support::days($task->due_date, $today);
            }

            $approvalStatus = match ($task->status) {
                'completed' => 'Approved / Completed',
                'under_review' => 'Under Review',
                'blocked' => 'Blocked',
                default => 'Pending Execution',
            };

            $taskDeliverableRows[] = [
                'project' => $m ? Support::link($m->project_number . ' · ' . $m->project_name, '/projects/' . $m->project_id) : '—',
                'milestone' => $m->title ?? '—',
                'item' => Support::link($task->task_number . ' · ' . $task->title, '/tasks/' . $task->id),
                'type' => 'Task',
                'assignee' => $people[(int) $task->assignee_user_id] ?? 'Unassigned',
                'planned_date' => Support::date($task->due_date),
                'completed_date' => Support::date($task->completed_at),
                'status' => Support::humanize($task->status),
                'delay_days' => $taskDelay > 0 ? $taskDelay . ' days' : '0',
                'approval_status' => $approvalStatus,
            ];
        }

        foreach ($allDeliverables as $deliv) {
            $m = $milestoneProjectLookup->get((int) $deliv->milestone_id);
            $delivDelay = 0;
            if ($deliv->status === 'accepted' && $deliv->accepted_at !== null && $deliv->due_date !== null) {
                if (substr($deliv->accepted_at, 0, 10) > substr($deliv->due_date, 0, 10)) {
                    $delivDelay = Support::days($deliv->due_date, $deliv->accepted_at);
                }
            } elseif ($deliv->due_date !== null && $deliv->due_date < $today && $deliv->status !== 'accepted') {
                $delivDelay = Support::days($deliv->due_date, $today);
            }

            $delivApproval = match ($deliv->status) {
                'accepted' => 'Approved / Accepted',
                'delivered' => 'Submitted / Reviewing',
                default => 'Pending Delivery',
            };

            $taskDeliverableRows[] = [
                'project' => $m ? Support::link($m->project_number . ' · ' . $m->project_name, '/projects/' . $m->project_id) : '—',
                'milestone' => $m->title ?? '—',
                'item' => $deliv->title,
                'type' => 'Deliverable',
                'assignee' => $people[(int) $deliv->accepted_by] ?? 'Project Lead',
                'planned_date' => Support::date($deliv->due_date),
                'completed_date' => Support::date($deliv->accepted_at),
                'status' => Support::humanize($deliv->status),
                'delay_days' => $delivDelay > 0 ? $delivDelay . ' days' : '0',
                'approval_status' => $delivApproval,
            ];
        }

        $r->section('Milestone Task & Deliverable Performance', [
            'project' => 'Project',
            'milestone' => 'Milestone',
            'item' => 'Task / Deliverable',
            'type' => 'Type',
            'assignee' => 'Assigned Employee',
            'planned_date' => 'Planned Date',
            'completed_date' => 'Actual Completion Date',
            'status' => 'Status',
            'delay_days' => 'Delay Days',
            'approval_status' => 'Approval Status',
        ], $taskDeliverableRows, 'Detailed breakdown of linked tasks and deliverables, tracking schedules, delay days, and approval status.');

        // Section 2: Milestone Dependency Analysis
        $dependencyRows = [];
        foreach ($milestonesByProject as $pid => $projectMilestones) {
            $sortedMs = $projectMilestones->sortBy('sort_order')->values();
            for ($k = 1; $k < $sortedMs->count(); $k++) {
                $currentM = $sortedMs[$k];
                $predecessorM = $sortedMs[$k - 1];

                $depStatus = match (true) {
                    $predecessorM->status === 'completed' => 'Resolved',
                    $predecessorM->due_date !== null && $predecessorM->due_date < $today => 'Blocked (Overdue)',
                    default => 'In Progress',
                };

                $impact = match (true) {
                    $depStatus === 'Blocked (Overdue)' => 'High - Milestone at risk',
                    $predecessorM->status === 'completed' => 'None - Ready for progression',
                    default => 'Normal Sequence',
                };

                $dependencyRows[] = [
                    'milestone' => $currentM->title,
                    'project' => Support::link($currentM->project_number . ' · ' . $currentM->project_name, '/projects/' . $currentM->project_id),
                    'dependent_milestone' => $predecessorM->title,
                    'dependency_type' => 'Finish-to-Start',
                    'dependency_status' => $depStatus,
                    'expected_date' => Support::date($predecessorM->due_date),
                    'actual_date' => Support::date($predecessorM->completed_at),
                    'impact' => $impact,
                ];
            }

            // Check if project has external dependencies
            if (isset($projectDeps[$pid])) {
                foreach ($projectDeps[$pid] as $pdep) {
                    $firstM = $sortedMs->first();
                    if ($firstM) {
                        $pdepStatus = $pdep->pred_completed !== null ? 'Resolved' : ($pdep->pred_due !== null && $pdep->pred_due < $today ? 'Blocked' : 'In Progress');
                        $dependencyRows[] = [
                            'milestone' => $firstM->title,
                            'project' => Support::link($firstM->project_number . ' · ' . $firstM->project_name, '/projects/' . $firstM->project_id),
                            'dependent_milestone' => 'Project: ' . $pdep->pred_number . ' · ' . $pdep->pred_name . ($pdep->note ? ' (' . $pdep->note . ')' : ''),
                            'dependency_type' => 'Cross-Project Predecessor',
                            'dependency_status' => $pdepStatus,
                            'expected_date' => Support::date($pdep->pred_due),
                            'actual_date' => Support::date($pdep->pred_completed),
                            'impact' => $pdepStatus === 'Blocked' ? 'High - External project delayed' : 'Normal',
                        ];
                    }
                }
            }
        }

        $r->section('Milestone Dependency Analysis', [
            'milestone' => 'Milestone Name',
            'project' => 'Project',
            'dependent_milestone' => 'Dependent Milestone',
            'dependency_type' => 'Dependency Type',
            'dependency_status' => 'Dependency Status',
            'expected_date' => 'Expected Completion Date',
            'actual_date' => 'Actual Completion Date',
            'impact' => 'Impact',
        ], $dependencyRows, 'Sequence dependencies and cross-project predecessor milestones determining critical delivery paths.', false, 'No milestone dependencies recorded for this selection.');

        // Section 3: Project Milestone Risk Analysis
        $projectRiskRows = [];
        foreach ($milestonesByProject as $pid => $projectMilestones) {
            $first = $projectMilestones->first();
            if (!$first) {
                continue;
            }

            $totalPM = $projectMilestones->count();
            $overduePM = $projectMilestones->filter(fn($m) => $m->due_date !== null && $m->due_date < $today && !in_array($m->status, Support::milestoneClosed(), true))->count();
            $completedPM = $projectMilestones->filter(fn($m) => $m->status === 'completed')->count();

            $pRisk = $projectRiskMap[$pid] ?? ['open' => 0, 'high' => 0, 'overdue_mitigations' => 0];
            $pScope = $projectScopeMap[$pid] ?? ['approved' => 0, 'pending' => 0, 'schedule_impact_count' => 0];

            $health = match (true) {
                $completedPM === $totalPM && $totalPM > 0 => 'Completed',
                $overduePM > 0 => 'Delayed',
                $pRisk['high'] > 0 || $pRisk['overdue_mitigations'] > 0 || $pScope['pending'] > 0 => 'At Risk',
                default => 'On Track',
            };

            $scheduleImpactStr = $pScope['schedule_impact_count'] > 0 ? $pScope['schedule_impact_count'] . ' scope changes recorded' : 'No delay';

            $projectRiskRows[] = [
                'project' => Support::link($first->project_number . ' · ' . $first->project_name, '/projects/' . $first->project_id),
                'lead' => $people[(int) ($first->lead_user_id ?: $first->owner_user_id)] ?? '—',
                'total_milestones' => $totalPM,
                'overdue_milestones' => $overduePM,
                'open_risks' => $pRisk['open'],
                'high_risks' => $pRisk['high'],
                'overdue_mitigations' => $pRisk['overdue_mitigations'],
                'approved_scope_changes' => $pScope['approved'],
                'pending_scope_changes' => $pScope['pending'],
                'schedule_impact' => $scheduleImpactStr,
                'health' => $health,
            ];
        }

        $r->section('Project Milestone Risk Analysis', [
            'project' => 'Project Name',
            'lead' => 'Project Lead',
            'total_milestones' => 'Total Milestones',
            'overdue_milestones' => 'Overdue Milestones',
            'open_risks' => 'Open Project Risks',
            'high_risks' => 'High Risks (Score >= 15)',
            'overdue_mitigations' => 'Overdue Risk Mitigations',
            'approved_scope_changes' => 'Approved Scope Changes',
            'pending_scope_changes' => 'Pending Scope Changes',
            'schedule_impact' => 'Schedule / Effort Impact',
            'health' => 'Overall Milestone Health',
        ], $projectRiskRows, 'Comprehensive risk, overdue mitigation, and scope change impact evaluation for active milestone projects.');

        // Section 4: Project Lead Performance
        $leadsGroup = $rows->groupBy(fn($m) => (int) ($m->lead_user_id ?: $m->owner_user_id));
        $projectLeadRows = [];

        foreach ($leadsGroup as $leadId => $leadMilestones) {
            $leadTotal = $leadMilestones->count();
            $leadCompleted = 0;
            $leadCompletedOnTime = 0;
            $leadCompletedLate = 0;
            $leadOverdue = 0;
            $leadPending = 0;
            $leadSumDelay = 0;
            $leadDelayedCount = 0;

            foreach ($leadMilestones as $lm) {
                $isCompleted = $lm->status === 'completed';
                $isOverdue = $lm->due_date !== null && $lm->due_date < $today && !in_array($lm->status, Support::milestoneClosed(), true);

                if ($isCompleted) {
                    $leadCompleted++;
                    if ($lm->due_date !== null && $lm->completed_at !== null && substr($lm->completed_at, 0, 10) > substr($lm->due_date, 0, 10)) {
                        $leadCompletedLate++;
                        $delay = Support::days($lm->due_date, $lm->completed_at);
                        $leadSumDelay += $delay;
                        $leadDelayedCount++;
                    } else {
                        $leadCompletedOnTime++;
                    }
                } elseif ($isOverdue) {
                    $leadOverdue++;
                    $delay = Support::days($lm->due_date, $today);
                    $leadSumDelay += $delay;
                    $leadDelayedCount++;
                } else {
                    $leadPending++;
                }
            }

            $leadCompRate = $leadTotal > 0 ? round(($leadCompleted / $leadTotal) * 100) : 0;
            $leadOnTimeRate = $leadCompleted > 0 ? round(($leadCompletedOnTime / $leadCompleted) * 100) : 0;
            $leadAvgDelay = $leadDelayedCount > 0 ? round($leadSumDelay / $leadDelayedCount, 1) : 0;

            $projectLeadRows[] = [
                'lead' => $people[$leadId] ?? 'Unassigned',
                'total_milestones' => $leadTotal,
                'completed' => $leadCompleted,
                'completed_on_time' => $leadCompletedOnTime,
                'completed_late' => $leadCompletedLate,
                'overdue' => $leadOverdue,
                'pending' => $leadPending,
                'completion_rate' => $leadCompRate . '%',
                'on_time_rate' => $leadOnTimeRate . '%',
                'avg_delay' => $leadAvgDelay . ' days',
            ];
        }

        usort($projectLeadRows, fn($a, $b) => $b['total_milestones'] <=> $a['total_milestones']);

        $r->section('Project Lead Performance', [
            'lead' => 'Project Lead',
            'total_milestones' => 'Total Assigned Milestones',
            'completed' => 'Completed',
            'completed_on_time' => 'Completed On Time',
            'completed_late' => 'Completed Late',
            'overdue' => 'Overdue',
            'pending' => 'Pending',
            'completion_rate' => 'Completion Rate (%)',
            'on_time_rate' => 'On-Time Completion Rate (%)',
            'avg_delay' => 'Average Delay (Days)',
        ], $projectLeadRows, 'Milestone delivery execution, timeliness, and average variance tracked by project lead.');

        // Section 5: Milestone Delay Analysis
        $delayAnalysisRows = [];
        $tasksByMilestone = $allTasks->groupBy('milestone_id');

        foreach ($delayedMilestones as $item) {
            $dm = $item['milestone'];
            $mid = (int) $dm->id;
            $linkedDelayedTasks = $tasksByMilestone->get($mid, collect())->filter(function ($t) use ($today) {
                return ($t->status === 'completed' && $t->completed_at !== null && $t->due_date !== null && substr($t->completed_at, 0, 10) > substr($t->due_date, 0, 10))
                    || ($t->due_date !== null && $t->due_date < $today && $t->status !== 'completed');
            });

            if ($linkedDelayedTasks->isNotEmpty()) {
                foreach ($linkedDelayedTasks as $lt) {
                    $taskDelayDays = $lt->status === 'completed' && $lt->completed_at
                        ? Support::days($lt->due_date, $lt->completed_at)
                        : Support::days($lt->due_date, $today);

                    $delayAnalysisRows[] = [
                        'project' => Support::link($dm->project_number . ' · ' . $dm->project_name, '/projects/' . $dm->project_id),
                        'milestone' => $dm->title,
                        'lead' => $people[(int) ($dm->lead_user_id ?: $dm->owner_user_id)] ?? '—',
                        'related_item' => Support::link($lt->task_number . ' · ' . $lt->title, '/tasks/' . $lt->id),
                        'assignee' => $people[(int) $lt->assignee_user_id] ?? 'Unassigned',
                        'planned_date' => Support::date($lt->due_date),
                        'actual_date' => Support::date($lt->completed_at),
                        'delay_days' => $taskDelayDays . ' days',
                        'delay_reason' => $lt->delay_reason ?: 'Task schedule overrun',
                        'status' => Support::humanize($lt->status),
                    ];
                }
            } else {
                $delayAnalysisRows[] = [
                    'project' => Support::link($dm->project_number . ' · ' . $dm->project_name, '/projects/' . $dm->project_id),
                    'milestone' => $dm->title,
                    'lead' => $people[(int) ($dm->lead_user_id ?: $dm->owner_user_id)] ?? '—',
                    'related_item' => 'Milestone Schedule Commitment',
                    'assignee' => $people[(int) ($dm->lead_user_id ?: $dm->owner_user_id)] ?? 'Project Lead',
                    'planned_date' => Support::date($dm->due_date),
                    'actual_date' => Support::date($dm->completed_at),
                    'delay_days' => $item['delay_days'] . ' days',
                    'delay_reason' => $item['class'] === 'Overdue' ? 'Milestone target date exceeded' : 'Delivered after planned deadline',
                    'status' => Support::humanize($dm->status),
                ];
            }
        }

        $r->section('Milestone Delay Analysis', [
            'project' => 'Project',
            'milestone' => 'Milestone',
            'lead' => 'Project Lead',
            'related_item' => 'Related Task / Deliverable',
            'assignee' => 'Assigned Employee',
            'planned_date' => 'Planned Due Date',
            'actual_date' => 'Actual Completion Date',
            'delay_days' => 'Delay Days',
            'delay_reason' => 'Recorded Delay Reason',
            'status' => 'Current Status',
        ], $delayAnalysisRows, 'Root cause inspection of delayed and overdue milestones and their blocking tasks.', false, 'No delayed milestones recorded for this selection.');

        // Notes
        if ($counts['Overdue'] > 0) {
            $r->note("{$counts['Overdue']} milestone(s) are currently overdue and require mitigation.");
        }
        if ($withoutTasksCount > 0) {
            $r->note("{$withoutTasksCount} milestone(s) currently have no linked tasks assigned.");
        }
        if ($truncated) {
            $r->note("Showing the first {$ctx->limit} milestones. Narrow your selection using the filters.");
        }

        return $r;
    }
}
