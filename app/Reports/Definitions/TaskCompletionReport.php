<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TaskCompletionReport extends Report
{
    public function key(): string
    {
        return 'task-completion';
    }

    public function title(): string
    {
        return 'Task completion report';
    }

    public function description(): string
    {
        return 'Of the tasks that fell due in the period: how many were finished, how many on time, and who or what is behind.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function requires(): array
    {
        return ['tasks.view'];
    }

    public function filters(): array
    {
        return ['period', 'unit', 'project', 'user'];
    }

    public function defaultPreset(): string
    {
        return 'this_month';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $today = $ctx->todayDate();
        $from = $ctx->fromDate() ?? $today;
        $to = $ctx->toDate() ?? $today;
        $closed = Support::taskClosed();
        $cap = (int) config('reports.aggregate_limit', 50000);

        $tasks = $ctx->applyPeriod($q->tasks()->where('tasks.status', '<>', 'cancelled'), 'tasks.due_date')
            ->select([
                'tasks.id',
                'tasks.task_number',
                'tasks.title',
                'tasks.assignee_user_id',
                'tasks.reviewer_user_id',
                'tasks.project_id',
                'tasks.organizational_unit_id',
                'tasks.status',
                'tasks.priority',
                'tasks.due_date',
                'tasks.original_due_date',
                'tasks.completed_at',
                'tasks.delay_reason',
                'tasks.estimated_hours',
            ])
            ->limit($cap + 1)
            ->get();

        $capped = $tasks->count() > $cap;
        $tasks = $tasks->take($cap);
        $taskIds = $tasks->pluck('id')->map(fn($id) => (int) $id)->all();

        $r = ReportResult::make();

        if ($tasks->isEmpty()) {
            $r->card('Completion rate', '0%', '0 of 0 tasks due in period finished', 'neutral')
                ->card('Completed on time', '0%', 'Against current approved deadlines', 'neutral')
                ->card('Completed on original deadline', '0%', 'Excludes tasks completed under approved extensions', 'neutral');

            $columns = [
                'name' => 'Assignee',
                'total' => 'Tasks due',
                'completed' => 'Completed',
                'on_time' => 'On time',
                'late' => 'Late',
                'open' => 'Still open',
                'overdue' => 'Open and overdue',
                'completion' => 'Completion rate',
                'punctuality' => 'On-time rate',
                'avg_delay' => 'Avg delay (days)',
            ];
            $r->section('By assignee', $columns, [], 'No tasks fell due within the selected reporting period.', false);
            $r->section('By project', ['name' => 'Project', ...array_slice($columns, 1)], [], 'No tasks fell due within the selected reporting period.', false);

            $r->note('Reporting period: ' . $from . ' – ' . $to . '. No tasks found matching the selected filters.');

            return $r;
        }

        // Query task status history for review, returns, and rework analysis
        $histories = DB::table('task_status_histories')
            ->whereIn('task_id', $taskIds)
            ->select(['task_id', 'from_status', 'to_status', 'reason', 'decision', 'created_at'])
            ->get();

        $taskReworkCounts = [];
        $taskReviewed = [];
        $taskApproved = [];

        foreach ($histories as $h) {
            $tid = (int) $h->task_id;
            $decision = strtolower((string) $h->decision);
            $toStatus = strtolower((string) $h->to_status);
            $fromStatus = strtolower((string) $h->from_status);

            if ($decision === 'returned' || $decision === 'rejected' || $toStatus === 'rework' || ($fromStatus === 'review' && in_array($toStatus, ['in_progress', 'todo', 'backlog'], true))) {
                $taskReworkCounts[$tid] = ($taskReworkCounts[$tid] ?? 0) + 1;
            }

            if ($decision === 'submitted' || $toStatus === 'review') {
                $taskReviewed[$tid] = true;
            }

            if ($decision === 'approved' || ($fromStatus === 'review' && $toStatus === 'completed')) {
                $taskApproved[$tid] = true;
            }
        }

        $blank = fn(): array => [
            'total' => 0,
            'completed' => 0,
            'on_time' => 0,
            'late' => 0,
            'open' => 0,
            'overdue' => 0,
            'delays' => [],
        ];
        $all = $blank();
        $allOnTimeOriginal = 0;
        $byUser = [];
        $byProject = [];
        $lateTasks = [];
        $overdueTasks = [];
        $blockedTasks = [];
        $delayReasonsMap = [];

        foreach ($tasks as $t) {
            $completed = $t->status === 'completed';
            $open = !in_array($t->status, $closed, true);
            $isBlocked = $t->status === 'blocked';
            $delay = null;
            $overdue = false;

            if ($completed && $t->completed_at !== null) {
                $completedDate = substr((string) $t->completed_at, 0, 10);
                $diff = Support::days($t->due_date, $completedDate);
                $delay = max(0, (int) $diff);

                $origDiff = Support::days($t->original_due_date ?? $t->due_date, $completedDate);
                if ($origDiff !== null && $origDiff <= 0) {
                    $allOnTimeOriginal++;
                }

                if ($delay > 0) {
                    $lateTasks[] = [
                        'task' => $t,
                        'delay' => $delay,
                        'completed_date' => $completedDate,
                    ];
                }
            } elseif ($open && $t->due_date !== null && $t->due_date < $today) {
                $overdue = true;
                $overdueDays = max(1, (int) Support::days($t->due_date, $today));
                $overdueTasks[] = [
                    'task' => $t,
                    'overdue_days' => $overdueDays,
                ];
            }

            if ($isBlocked) {
                $blockedTasks[] = $t;
            }

            // Track delay reasons
            if (($delay !== null && $delay > 0) || $overdue || $isBlocked) {
                $rawReason = trim((string) $t->delay_reason);
                $reasonLabel = $rawReason !== '' ? $rawReason : ($isBlocked ? 'Blocked by dependency' : 'Deadline exceeded / Unspecified');
                $delayDaysVal = $delay ?? ($overdue ? ($overdueDays ?? 1) : 0);

                $delayReasonsMap[$reasonLabel] ??= ['count' => 0, 'delays' => []];
                $delayReasonsMap[$reasonLabel]['count']++;
                if ($delayDaysVal > 0) {
                    $delayReasonsMap[$reasonLabel]['delays'][] = $delayDaysVal;
                }
            }

            $userKey = (int) ($t->assignee_user_id ?? 0);
            $projectKey = (int) ($t->project_id ?? 0);

            $apply = function (array &$b) use ($completed, $open, $overdue, $delay): void {
                $b['total']++;
                $b['completed'] += $completed ? 1 : 0;
                $b['open'] += $open ? 1 : 0;
                $b['overdue'] += $overdue ? 1 : 0;

                if ($delay !== null) {
                    if ($delay === 0) {
                        $b['on_time']++;
                    } else {
                        $b['late']++;
                        $b['delays'][] = $delay;
                    }
                }
            };

            $byUser[$userKey] ??= $blank();
            $byProject[$projectKey] ??= $blank();

            $apply($all);
            $apply($byUser[$userKey]);
            $apply($byProject[$projectKey]);
        }

        // ==========================================
        // PREVIOUS PERIOD COMPARISON
        // ==========================================
        $prevAll = ['total' => 0, 'completed' => 0, 'on_time' => 0, 'on_time_original' => 0];
        if ($ctx->hasPeriod()) {
            $prevPeriod = $ctx->previousPeriod();
            if ($prevPeriod !== null) {
                $prevFrom = $prevPeriod[0]->toDateString();
                $prevTo = $prevPeriod[1]->toDateString();

                $prevTasks = $q->tasks()
                    ->where('tasks.status', '<>', 'cancelled')
                    ->where('tasks.due_date', '>=', $prevFrom)
                    ->where('tasks.due_date', '<=', $prevTo)
                    ->select(['tasks.id', 'tasks.status', 'tasks.due_date', 'tasks.original_due_date', 'tasks.completed_at'])
                    ->get();

                foreach ($prevTasks as $pt) {
                    $prevAll['total']++;
                    if ($pt->status === 'completed' && $pt->completed_at !== null) {
                        $prevAll['completed']++;
                        $cDate = substr((string) $pt->completed_at, 0, 10);
                        if ((int) Support::days($pt->due_date, $cDate) <= 0) {
                            $prevAll['on_time']++;
                        }
                        if ((int) Support::days($pt->original_due_date ?? $pt->due_date, $cDate) <= 0) {
                            $prevAll['on_time_original']++;
                        }
                    }
                }
            }
        }

        $completionRate = $all['total'] > 0 ? round(($all['completed'] / $all['total']) * 100) : 0;
        $onTimeRate = $all['completed'] > 0 ? round(($all['on_time'] / $all['completed']) * 100) : 0;
        $originalRate = $all['completed'] > 0 ? round(($allOnTimeOriginal / $all['completed']) * 100) : 0;

        $prevCompletionRate = $prevAll['total'] > 0 ? round(($prevAll['completed'] / $prevAll['total']) * 100) : null;
        $prevOnTimeRate = $prevAll['completed'] > 0 ? round(($prevAll['on_time'] / $prevAll['completed']) * 100) : null;
        $prevOrigRate = $prevAll['completed'] > 0 ? round(($prevAll['on_time_original'] / $prevAll['completed']) * 100) : null;

        $compCompletion = $ctx->hasPeriod() ? $this->comparison($completionRate, $prevCompletionRate, false, true) : null;
        $compOnTime = $ctx->hasPeriod() ? $this->comparison($onTimeRate, $prevOnTimeRate, false, true) : null;
        $compOriginal = $ctx->hasPeriod() ? $this->comparison($originalRate, $prevOrigRate, false, true) : null;

        // ==========================================
        // 1. THE 3 COMPACT KPI CARDS
        // ==========================================
        $toneCompletion = $completionRate >= 80 ? 'good' : ($completionRate >= 50 ? 'warn' : ($all['total'] > 0 ? 'bad' : 'neutral'));
        $toneOnTime = $onTimeRate >= 80 ? 'good' : ($onTimeRate >= 50 ? 'warn' : ($all['completed'] > 0 ? 'bad' : 'neutral'));
        $toneOriginal = $originalRate >= 75 ? 'good' : ($originalRate >= 50 ? 'warn' : ($all['completed'] > 0 ? 'bad' : 'neutral'));

        $r->card(
            'Completion rate',
            $completionRate . '%',
            $all['completed'] . ' of ' . $all['total'] . ' tasks due in period finished',
            $toneCompletion,
            $compCompletion
        );

        $r->card(
            'Completed on time',
            $onTimeRate . '%',
            $all['on_time'] . ' of ' . $all['completed'] . ' finished within approved deadline',
            $toneOnTime,
            $compOnTime
        );

        $r->card(
            'Completed on original deadline',
            $originalRate . '%',
            $allOnTimeOriginal . ' finished without deadline extensions',
            $toneOriginal,
            $compOriginal
        );

        // ==========================================
        // 2. ANALYTICS CHARTS (Task Performance Overview)
        // ==========================================
        // Chart 1: Tasks Due, Completed, On Time, Late, Open, Overdue (Column Chart)
        $r->chart('Task delivery lifecycle overview', [
            ['key' => 'due', 'label' => 'Tasks Due', 'value' => (float) $all['total'], 'tone' => 'neutral'],
            ['key' => 'completed', 'label' => 'Completed Tasks', 'value' => (float) $all['completed'], 'tone' => 'good'],
            ['key' => 'on_time', 'label' => 'Completed On Time', 'value' => (float) $all['on_time'], 'tone' => 'good'],
            ['key' => 'late', 'label' => 'Completed Late', 'value' => (float) $all['late'], 'tone' => 'warn'],
            ['key' => 'open', 'label' => 'Still Open', 'value' => (float) $all['open'], 'tone' => 'neutral'],
            ['key' => 'overdue', 'label' => 'Open and Overdue', 'value' => (float) $all['overdue'], 'tone' => 'bad'],
        ], 'column');

        // Chart 2: Completed vs Still Open Work Distribution (Donut Chart)
        $stillOpenOnSchedule = max(0, $all['open'] - $all['overdue']);
        $r->chart('Completed vs open work distribution', [
            ['key' => 'done_on_time', 'label' => 'Completed On Time', 'value' => (float) $all['on_time'], 'tone' => 'good'],
            ['key' => 'done_late', 'label' => 'Completed Late', 'value' => (float) $all['late'], 'tone' => 'warn'],
            ['key' => 'open_on_track', 'label' => 'Still Open (On Schedule)', 'value' => (float) $stillOpenOnSchedule, 'tone' => 'neutral'],
            ['key' => 'open_overdue', 'label' => 'Open and Overdue', 'value' => (float) $all['overdue'], 'tone' => 'bad'],
        ], 'donut');

        // Chart 3: Top Assignees - Completed vs Overdue (Grouped Chart)
        $assigneeChartGroups = [];
        $userNames = Support::userNames(array_keys($byUser));
        foreach ($byUser as $uid => $b) {
            if ($b['total'] > 0) {
                $label = $uid === 0 ? 'Unassigned' : ($userNames[$uid] ?? 'User #' . $uid);
                $assigneeChartGroups[] = [
                    'key' => (string) $uid,
                    'label' => Str::limit($label, 18),
                    'planned' => (float) $b['completed'],
                    'delivered' => (float) $b['overdue'],
                ];
            }
        }
        if ($assigneeChartGroups !== []) {
            usort($assigneeChartGroups, fn($a, $b) => ($b['planned'] + $b['delivered']) <=> ($a['planned'] + $a['delivered']));
            $r->groupedChart('Tasks completed vs overdue backlog by assignee', array_slice($assigneeChartGroups, 0, 8), ['Completed Tasks', 'Overdue Backlog']);
        }

        // Chart 4: Common Delay Causes (Bar Chart)
        if ($delayReasonsMap !== []) {
            $reasonChartPoints = [];
            foreach ($delayReasonsMap as $reason => $data) {
                $reasonChartPoints[] = [
                    'label' => Str::limit($reason, 24),
                    'value' => (float) $data['count'],
                    'tone' => 'warn',
                ];
            }
            usort($reasonChartPoints, fn($a, $b) => $b['value'] <=> $a['value']);
            $r->chart('Common delay causes by task frequency', array_slice($reasonChartPoints, 0, 6), 'bar');
        }

        // ==========================================
        // 3. MAIN TABLE A: BY ASSIGNEE (10 COLUMNS)
        // ==========================================
        $userRows = [];
        foreach ($byUser as $id => $b) {
            $label = $id === 0 ? 'Unassigned' : ($userNames[$id] ?? 'User #' . $id);
            $userRows[] = $this->row($label, $b);
        }
        usort($userRows, fn(array $a, array $b) => $b['total'] <=> $a['total'] ?: strcasecmp((string) $a['name'], (string) $b['name']));

        $tableColumns = [
            'name' => 'Assignee',
            'total' => 'Tasks Due',
            'completed' => 'Completed',
            'on_time' => 'On Time',
            'late' => 'Late',
            'open' => 'Still Open',
            'overdue' => 'Open and Overdue',
            'completion' => 'Completion Rate',
            'punctuality' => 'On-Time Rate',
            'avg_delay' => 'Average Delay (Days)',
        ];

        $r->section('By assignee', $tableColumns, $userRows, 'Task volume, delivery completion rate, punctuality, and delay variance per individual assignee.');

        // ==========================================
        // 4. MAIN TABLE B: BY PROJECT (10 COLUMNS)
        // ==========================================
        $projectRows = [];
        $projects = $byProject === [] ? collect() : DB::table('projects')
            ->whereIn('id', array_keys($byProject))
            ->get(['id', 'project_number', 'name'])
            ->keyBy('id');

        foreach ($byProject as $id => $b) {
            if ($id === 0) {
                $label = 'No project';
            } elseif (isset($projects[$id])) {
                $p = $projects[$id];
                $label = Support::link($p->project_number . ' · ' . $p->name, '/projects/' . $p->id);
            } else {
                $label = 'Project #' . $id;
            }
            $projectRows[] = $this->row($label, $b);
        }
        usort($projectRows, fn(array $a, array $b) => $b['total'] <=> $a['total']);

        $r->section('By project', [
            'name' => 'Project',
            'total' => 'Tasks Due',
            'completed' => 'Completed',
            'on_time' => 'Completed On Time',
            'late' => 'Completed Late',
            'open' => 'Still Open',
            'overdue' => 'Open and Overdue',
            'completion' => 'Completion Rate',
            'punctuality' => 'On-Time Rate',
            'avg_delay' => 'Average Delay (Days)',
        ], $projectRows, 'Task performance aggregated across active projects. Highlights project-level overdue accumulation and delay risk.');

        // ==========================================
        // 5. TASK DELAY ROOT-CAUSE & REWORK MONITORING
        // ==========================================
        $firstPassCount = 0;
        $reviewedCount = count($taskReviewed);
        foreach ($taskApproved as $tid => $_) {
            if (($taskReworkCounts[$tid] ?? 0) === 0) {
                $firstPassCount++;
            }
        }
        $returnedTasksCount = count($taskReworkCounts);
        $totalReworkCycles = array_sum($taskReworkCounts);
        $blockedCount = count($blockedTasks);
        $latePct = $all['completed'] > 0 ? round(($all['late'] / $all['completed']) * 100) : 0;
        $firstPassPct = $reviewedCount > 0 ? round(($firstPassCount / $reviewedCount) * 100) . '%' : '—';

        $reworkRows = [
            [
                'indicator' => 'Late completion rate',
                'value' => $latePct . '%',
                'target' => '< 15%',
                'evaluation' => $latePct <= 15 ? 'Healthy' : 'Schedule slippage detected',
            ],
            [
                'indicator' => 'First-pass approval rate',
                'value' => $firstPassPct,
                'target' => '≥ 90%',
                'evaluation' => $reviewedCount === 0 ? 'No reviewed tasks' : ($firstPassPct >= 90 ? 'Optimal quality' : 'Rework iterations required'),
            ],
            [
                'indicator' => 'Returned / rejected tasks',
                'value' => $returnedTasksCount . ' task(s)',
                'target' => '0 tasks',
                'evaluation' => $returnedTasksCount === 0 ? 'Zero rejections' : 'Quality revisions requested',
            ],
            [
                'indicator' => 'Total rework review cycles',
                'value' => $totalReworkCycles . ' cycle(s)',
                'target' => '0 cycles',
                'evaluation' => $totalReworkCycles === 0 ? 'No review cycles' : 'Rework review effort spent',
            ],
            [
                'indicator' => 'Blocked task frequency',
                'value' => $blockedCount . ' task(s)',
                'target' => '0 blocked',
                'evaluation' => $blockedCount === 0 ? 'Zero blockers' : 'Active dependency bottlenecks',
            ],
            [
                'indicator' => 'Average delay on late deliverables',
                'value' => Support::avg($all['delays']) . ' days',
                'target' => '0 days',
                'evaluation' => count($all['delays']) === 0 ? 'Zero delay' : 'Delivery variance logged',
            ],
        ];

        $r->section('Task delay root-causes and rework analysis', [
            'indicator' => 'Quality & Timeliness Indicator',
            'value' => 'Observed Value',
            'target' => 'Target Benchmark',
            'evaluation' => 'Health Evaluation',
        ], $reworkRows, 'Assessment of first-pass review quality, rework iteration frequency, late delivery rate, and execution impediments.');

        // ==========================================
        // 6. COMMON DELAY REASONS TABLE
        // ==========================================
        $totalDelayedTasks = count($lateTasks) + count($overdueTasks) + count($blockedTasks);
        $reasonRows = [];
        foreach ($delayReasonsMap as $reason => $data) {
            $reasonRows[] = [
                'reason' => $reason,
                'task_count' => $data['count'],
                'share' => $totalDelayedTasks > 0 ? round(($data['count'] / $totalDelayedTasks) * 100) . '%' : '—',
                'avg_delay' => Support::avg($data['delays']) . ' days',
            ];
        }
        usort($reasonRows, fn($a, $b) => $b['task_count'] <=> $a['task_count']);

        if ($reasonRows !== []) {
            $r->section('Common delay reasons and frequency', [
                'reason' => 'Delay Reason / Blocker',
                'task_count' => 'Tasks Affected',
                'share' => 'Share of Delayed Tasks',
                'avg_delay' => 'Average Delay (Days)',
            ], $reasonRows, 'Categorized reasons provided for delivery delays, overdue tasks, and blocked workflows.');
        }

        // ==========================================
        // 7. TASKS REQUIRING ATTENTION
        // ==========================================
        $attentionRows = [];
        foreach ($tasks as $t) {
            $tid = (int) $t->id;
            $reworkCount = $taskReworkCounts[$tid] ?? 0;
            $isBlocked = $t->status === 'blocked';
            $isOverdue = !in_array($t->status, $closed, true) && $t->due_date !== null && $t->due_date < $today;

            if ($isOverdue || $isBlocked || $reworkCount > 0) {
                $overdueDays = $isOverdue ? Support::days($t->due_date, $today) : null;
                $issue = match (true) {
                    $isBlocked => 'Blocked: ' . ($t->delay_reason ?: 'Execution dependency blocked'),
                    $reworkCount > 1 => "Repeatedly returned ({$reworkCount} rework cycles)",
                    $isOverdue && $overdueDays !== null && $overdueDays > 7 => "Severely overdue (+{$overdueDays}d late)",
                    $isOverdue => "Overdue (+{$overdueDays}d late)",
                    $reworkCount === 1 => 'Returned for review revision',
                    default => 'Delivery attention required',
                };

                $action = match (true) {
                    $isBlocked => 'Resolve blocker dependency in daily standup',
                    $reworkCount > 0 => 'Clarify review requirements with reviewer',
                    $isOverdue && $overdueDays !== null && $overdueDays > 7 => 'Escalate to project lead and re-baseline due date',
                    default => 'Expedite task completion with assignee',
                };

                $p = $projects->get((int) $t->project_id);
                $projectLabel = $p ? Support::link($p->project_number . ' · ' . $p->name, '/projects/' . $p->id) : '—';
                $taskLink = Support::link($t->task_number . ' · ' . $t->title, '/tasks/' . $t->id);
                $assigneeName = $userNames[(int) $t->assignee_user_id] ?? ($t->assignee_user_id ? 'User #' . $t->assignee_user_id : 'Unassigned');

                $attentionRows[] = [
                    'task' => $taskLink,
                    'project' => $projectLabel,
                    'assignee' => $assigneeName,
                    'priority' => Support::humanize($t->priority),
                    'status' => Support::statusLabel('task', $t->status),
                    'due_date' => Support::date($t->due_date),
                    'issue' => $issue,
                    'delay_reason' => (string) ($t->delay_reason ?: '—'),
                    'action_required' => $action,
                ];
            }
        }

        if ($attentionRows !== []) {
            $r->section('Tasks requiring attention', [
                'task' => 'Task',
                'project' => 'Project',
                'assignee' => 'Assignee',
                'priority' => 'Priority',
                'status' => 'Status',
                'due_date' => 'Due Date',
                'issue' => 'Primary Issue',
                'delay_reason' => 'Delay Reason / Notes',
                'action_required' => 'Action Required',
            ], $attentionRows, 'Urgent deliverables that are overdue, blocked by dependencies, or repeatedly returned for rework.');
        }

        // ==========================================
        // 8. DETAILED COMPLETED LATE LOG
        // ==========================================
        if ($lateTasks !== []) {
            usort($lateTasks, fn($a, $b) => $b['delay'] <=> $a['delay']);
            $lateRows = [];
            foreach (array_slice($lateTasks, 0, $ctx->limit) as $item) {
                $t = $item['task'];
                $p = $projects->get((int) $t->project_id);
                $lateRows[] = [
                    'task' => Support::link($t->task_number . ' · ' . $t->title, '/tasks/' . $t->id),
                    'project' => $p ? Support::link($p->project_number . ' · ' . $p->name, '/projects/' . $p->id) : '—',
                    'assignee' => $userNames[(int) $t->assignee_user_id] ?? ($t->assignee_user_id ? 'User #' . $t->assignee_user_id : 'Unassigned'),
                    'priority' => Support::humanize($t->priority),
                    'due_date' => Support::date($t->due_date),
                    'completed_at' => Support::date($item['completed_date']),
                    'days_late' => '+' . $item['delay'] . 'd',
                    'delay_reason' => (string) ($t->delay_reason ?: '—'),
                ];
            }

            $r->section('Completed late', [
                'task' => 'Task',
                'project' => 'Project',
                'assignee' => 'Assignee',
                'priority' => 'Priority',
                'due_date' => 'Target Due Date',
                'completed_at' => 'Actual Completion',
                'days_late' => 'Days Late',
                'delay_reason' => 'Delay Reason',
            ], $lateRows, 'Tasks completed past their planned deadline, sorted by delay variance.', count($lateTasks) > $ctx->limit);
        }

        // ==========================================
        // 9. DETAILED STILL OPEN AND OVERDUE LOG
        // ==========================================
        if ($overdueTasks !== []) {
            usort($overdueTasks, fn($a, $b) => $b['overdue_days'] <=> $a['overdue_days']);
            $overdueRows = [];
            foreach (array_slice($overdueTasks, 0, $ctx->limit) as $item) {
                $t = $item['task'];
                $p = $projects->get((int) $t->project_id);
                $overdueRows[] = [
                    'task' => Support::link($t->task_number . ' · ' . $t->title, '/tasks/' . $t->id),
                    'project' => $p ? Support::link($p->project_number . ' · ' . $p->name, '/projects/' . $p->id) : '—',
                    'assignee' => $userNames[(int) $t->assignee_user_id] ?? ($t->assignee_user_id ? 'User #' . $t->assignee_user_id : 'Unassigned'),
                    'priority' => Support::humanize($t->priority),
                    'status' => Support::statusLabel('task', $t->status),
                    'due_date' => Support::date($t->due_date),
                    'days_overdue' => '+' . $item['overdue_days'] . 'd',
                    'delay_reason' => (string) ($t->delay_reason ?: '—'),
                ];
            }

            $r->section('Still open and overdue', [
                'task' => 'Task',
                'project' => 'Project',
                'assignee' => 'Assignee',
                'priority' => 'Priority',
                'status' => 'Status',
                'due_date' => 'Due Date',
                'days_overdue' => 'Days Overdue',
                'delay_reason' => 'Delay Reason',
            ], $overdueRows, 'Open tasks with past due dates, sorted by days overdue.', count($overdueTasks) > $ctx->limit);
        }

        if ($capped) {
            $r->note('More than ' . number_format($cap) . ' tasks matched; the figures cover the first ' . number_format($cap) . '. Narrow the period or filters.');
        } else {
            $r->note('Reporting period: ' . $from . ' – ' . $to . '. Figures evaluate tasks with deadlines falling within this window. Open tasks and overdue backlog are active snapshots as of today (' . $today . ').');
        }

        return $r;
    }

    /**
     * @param  string|array<string, mixed>  $name
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private function row(string|array $name, array $b): array
    {
        return [
            'name' => $name,
            'total' => $b['total'],
            'completed' => $b['completed'],
            'on_time' => $b['on_time'],
            'late' => $b['late'],
            'open' => $b['open'],
            'overdue' => $b['overdue'],
            'completion' => Support::pct($b['completed'], $b['total']),
            'punctuality' => Support::pct($b['on_time'], $b['completed']),
            'avg_delay' => count($b['delays']) > 0 ? Support::avg($b['delays']) . 'd' : '—',
        ];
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
}
