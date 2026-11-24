<?php

namespace App\Reports\Definitions;

use App\Authorization\AccessResolver;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportQueries;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class WeeklyDepartmentReport extends Report
{
    public function key(): string
    {
        return 'weekly-department';
    }

    public function title(): string
    {
        return 'Weekly department report';
    }

    public function description(): string
    {
        return 'Compare department performance across tasks, tickets, weekly commitments, and meetings.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function filters(): array
    {
        return ['period', 'unit', 'project', 'user', 'task_status', 'ticket_priority'];
    }

    public function defaultPreset(): string
    {
        return 'this_week';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $user = $ctx->user;
        $from = (string) $ctx->fromDate();
        $to = (string) $ctx->toDate();
        $today = $ctx->todayDate();
        $fromTs = (string) $ctx->fromTs();
        $toTs = (string) $ctx->toTs();
        $canSeeUnits = $user->can('organizational_units.view');

        $r = ReportResult::make()->skipSectionCharts();

        // 1. Fetch accessible departments
        $unitsQuery = DB::table('organizational_units')->where('is_active', true);
        if (!$canSeeUnits) {
            $unitsQuery->whereIn('id', app(AccessResolver::class)->unitIdsOf($user));
        }
        if ($ctx->unitIds !== null) {
            $unitsQuery->whereIn('id', $ctx->unitIds);
        }
        $accessibleUnits = $unitsQuery->orderBy('name')->get()->keyBy('id');

        /** @var array<int, array<string, mixed>> $deptMetrics */
        $deptMetrics = [];
        $initDept = function (int $uid) use (&$deptMetrics, $accessibleUnits): void {
            if (!isset($deptMetrics[$uid])) {
                $unitObj = $accessibleUnits->get($uid);
                $name = $uid === 0 ? 'Project-level (No Department)' : ($unitObj->name ?? 'Unit #' . $uid);
                $deptMetrics[$uid] = [
                    'id' => $uid,
                    'name' => $name,
                    // Tasks
                    'tasks_due' => 0,
                    'tasks_done' => 0,
                    'tasks_on_time' => 0,
                    'tasks_late' => 0,
                    'tasks_overdue' => 0,
                    'tasks_blocked' => 0,
                    'tasks_pending' => 0,
                    'tasks_in_progress' => 0,
                    // Tickets
                    'tickets_opened' => 0,
                    'tickets_resolved' => 0,
                    'tickets_open' => 0,
                    'tickets_high' => 0,
                    'tickets_critical' => 0,
                    'tickets_response_met' => 0,
                    'tickets_resolution_met' => 0,
                    'tickets_breached' => 0,
                    // Commitments
                    'plans_count' => 0,
                    'commitments_planned' => 0,
                    'commitments_delivered' => 0,
                    'commitments_carried' => 0,
                    'commitments_missed' => 0,
                    // Meetings
                    'meetings_scheduled' => 0,
                    'meetings_held' => 0,
                    'meetings_cancelled' => 0,
                    'action_items_total' => 0,
                    'action_items_done' => 0,
                    'action_items_pending' => 0,
                ];
            }
        };

        // Populate known accessible units
        foreach ($accessibleUnits as $u) {
            $initDept((int) $u->id);
        }

        // Global overview counters
        $globalTasks = [
            'due' => 0,
            'done' => 0,
            'on_time' => 0,
            'late' => 0,
            'overdue' => 0,
            'blocked' => 0,
            'in_progress' => 0,
            'pending' => 0,
        ];
        $globalTickets = [
            'opened' => 0,
            'resolved' => 0,
            'open' => 0,
            'high' => 0,
            'critical' => 0,
            'near_sla' => 0,
            'breached' => 0,
        ];
        $globalCommitments = [
            'planned' => 0,
            'delivered' => 0,
            'carried' => 0,
            'missed' => 0,
        ];
        $globalMeetings = [
            'scheduled' => 0,
            'held' => 0,
            'cancelled' => 0,
            'actions_total' => 0,
            'actions_done' => 0,
            'actions_pending' => 0,
        ];

        // ==========================================
        // 2. QUERY TASKS
        // ==========================================
        if ($user->can('tasks.view')) {
            $closed = Support::taskClosed();
            $taskQ = $q->tasks();
            if ($ctx->taskStatus) {
                $taskQ->where('tasks.status', $ctx->taskStatus);
            }

            // Tasks due in the week
            $dueTasks = (clone $taskQ)
                ->whereBetween('tasks.due_date', [$from, $to])
                ->selectRaw('tasks.organizational_unit_id as uid, count(*) as c')
                ->groupBy('tasks.organizational_unit_id')
                ->get();
            foreach ($dueTasks as $row) {
                $uid = (int) ($row->uid ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['tasks_due'] += (int) $row->c;
                $globalTasks['due'] += (int) $row->c;
            }

            // Tasks completed in the week
            $completedTasks = (clone $taskQ)
                ->whereBetween('tasks.completed_at', [$fromTs, $toTs])
                ->select([
                    'tasks.id',
                    'tasks.organizational_unit_id',
                    'tasks.completed_at',
                    'tasks.due_date',
                    'tasks.original_due_date',
                ])
                ->get();

            foreach ($completedTasks as $t) {
                $uid = (int) ($t->organizational_unit_id ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['tasks_done']++;
                $globalTasks['done']++;

                $targetDue = $t->due_date ?: $t->original_due_date;
                $completedDate = CarbonImmutable::parse($t->completed_at)->toDateString();
                $isOnTime = $targetDue === null || $completedDate <= (string) $targetDue;

                if ($isOnTime) {
                    $deptMetrics[$uid]['tasks_on_time']++;
                    $globalTasks['on_time']++;
                } else {
                    $deptMetrics[$uid]['tasks_late']++;
                    $globalTasks['late']++;
                }
            }

            // Snapshot: currently overdue tasks
            $overdueTasks = (clone $taskQ)
                ->whereNotIn('tasks.status', $closed)
                ->where('tasks.due_date', '<', $today)
                ->selectRaw('tasks.organizational_unit_id as uid, count(*) as c')
                ->groupBy('tasks.organizational_unit_id')
                ->get();
            foreach ($overdueTasks as $row) {
                $uid = (int) ($row->uid ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['tasks_overdue'] += (int) $row->c;
                $globalTasks['overdue'] += (int) $row->c;
            }

            // Snapshot: currently blocked tasks
            $blockedTasks = (clone $taskQ)
                ->whereIn('tasks.status', Support::taskBlocked())
                ->selectRaw('tasks.organizational_unit_id as uid, count(*) as c')
                ->groupBy('tasks.organizational_unit_id')
                ->get();
            foreach ($blockedTasks as $row) {
                $uid = (int) ($row->uid ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['tasks_blocked'] += (int) $row->c;
                $globalTasks['blocked'] += (int) $row->c;
            }

            // Snapshot: in progress
            $inProgTasks = (clone $taskQ)
                ->where('tasks.status', 'in_progress')
                ->selectRaw('tasks.organizational_unit_id as uid, count(*) as c')
                ->groupBy('tasks.organizational_unit_id')
                ->get();
            foreach ($inProgTasks as $row) {
                $uid = (int) ($row->uid ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['tasks_in_progress'] += (int) $row->c;
                $globalTasks['in_progress'] += (int) $row->c;
            }

            // Snapshot: pending
            $pendingTasks = (clone $taskQ)
                ->whereNotIn('tasks.status', array_merge($closed, Support::taskBlocked(), ['in_progress']))
                ->selectRaw('tasks.organizational_unit_id as uid, count(*) as c')
                ->groupBy('tasks.organizational_unit_id')
                ->get();
            foreach ($pendingTasks as $row) {
                $uid = (int) ($row->uid ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['tasks_pending'] += (int) $row->c;
                $globalTasks['pending'] += (int) $row->c;
            }
        }

        // ==========================================
        // 3. QUERY TICKETS
        // ==========================================
        if ($user->can('tickets.view')) {
            $closed = Support::ticketClosed();
            $ticketQ = $q->tickets();
            if ($ctx->ticketPriority) {
                $ticketQ->where('tickets.priority', $ctx->ticketPriority);
            }

            // Tickets opened in week
            $openedTickets = (clone $ticketQ)
                ->whereBetween('tickets.reported_on', [$from, $to])
                ->select([
                    'tickets.id',
                    'tickets.organizational_unit_id',
                    'tickets.first_responded_at',
                    'tickets.first_response_due_at',
                ])
                ->get();
            foreach ($openedTickets as $t) {
                $uid = (int) ($t->organizational_unit_id ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['tickets_opened']++;
                $globalTickets['opened']++;

                if ($t->first_responded_at && (!$t->first_response_due_at || $t->first_responded_at <= $t->first_response_due_at)) {
                    $deptMetrics[$uid]['tickets_response_met']++;
                }
            }

            // Tickets resolved in week
            $resolvedTickets = (clone $ticketQ)
                ->whereBetween('tickets.resolved_at', [$fromTs, $toTs])
                ->select([
                    'tickets.id',
                    'tickets.organizational_unit_id',
                    'tickets.resolved_at',
                    'tickets.resolution_due_at',
                ])
                ->get();
            foreach ($resolvedTickets as $t) {
                $uid = (int) ($t->organizational_unit_id ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['tickets_resolved']++;
                $globalTickets['resolved']++;

                if (!$t->resolution_due_at || $t->resolved_at <= $t->resolution_due_at) {
                    $deptMetrics[$uid]['tickets_resolution_met']++;
                }
            }

            // Snapshot: open backlog
            $openTickets = (clone $ticketQ)
                ->whereNotIn('tickets.status', $closed)
                ->select([
                    'tickets.id',
                    'tickets.organizational_unit_id',
                    'tickets.priority',
                    'tickets.severity',
                    'tickets.sla_status',
                    'tickets.sla_breached',
                    'tickets.resolution_due_at',
                ])
                ->get();

            foreach ($openTickets as $t) {
                $uid = (int) ($t->organizational_unit_id ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['tickets_open']++;
                $globalTickets['open']++;

                $isHigh = in_array($t->priority, ['high', 'urgent', 'critical'], true) || in_array($t->severity, ['high', 'critical'], true);
                if ($isHigh) {
                    $deptMetrics[$uid]['tickets_high']++;
                    $globalTickets['high']++;
                }

                if ($t->priority === 'critical' || $t->severity === 'critical') {
                    $deptMetrics[$uid]['tickets_critical']++;
                    $globalTickets['critical']++;
                }

                if ($t->sla_status === 'warning' || ($t->resolution_due_at && $t->resolution_due_at <= CarbonImmutable::parse($today)->addHours(24)->toDateTimeString())) {
                    $globalTickets['near_sla']++;
                }

                if ($t->sla_breached) {
                    $deptMetrics[$uid]['tickets_breached']++;
                    $globalTickets['breached']++;
                }
            }
        }

        // ==========================================
        // 4. QUERY WEEKLY COMMITMENTS
        // ==========================================
        if ($user->can('weekly_plans.view')) {
            $deliveredStatuses = Support::commitmentDelivered();
            $missedStatuses = Support::commitmentMissed();
            $carriedStatuses = Support::commitmentCarried();

            $commitments = $q->commitments()
                ->where('weekly_plans.period_start', '<=', $to)
                ->where('weekly_plans.period_end', '>=', $from)
                ->select([
                    'weekly_commitments.id',
                    'weekly_commitments.status',
                    'weekly_commitments.due_date',
                    'weekly_plans.id as plan_id',
                    'weekly_plans.organizational_unit_id as unit_id',
                ])
                ->get();

            $planMap = [];
            foreach ($commitments as $c) {
                $uid = (int) ($c->unit_id ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['commitments_planned']++;
                $globalCommitments['planned']++;

                $planMap[$uid][$c->plan_id] = true;

                $st = (string) $c->status;
                if (in_array($st, $deliveredStatuses, true)) {
                    $deptMetrics[$uid]['commitments_delivered']++;
                    $globalCommitments['delivered']++;
                } elseif (in_array($st, $carriedStatuses, true)) {
                    $deptMetrics[$uid]['commitments_carried']++;
                    $globalCommitments['carried']++;
                } elseif (in_array($st, $missedStatuses, true)) {
                    $deptMetrics[$uid]['commitments_missed']++;
                    $globalCommitments['missed']++;
                }
            }

            foreach ($planMap as $uid => $pMap) {
                $deptMetrics[$uid]['plans_count'] = count($pMap);
            }
        }

        // ==========================================
        // 5. QUERY MEETINGS
        // ==========================================
        if ($user->can('meetings.view')) {
            $meetingsList = $q->meetings()
                ->whereBetween('meetings.starts_at', [$fromTs, $toTs])
                ->select([
                    'meetings.id',
                    'meetings.organizational_unit_id',
                    'meetings.status',
                ])
                ->get();

            $meetingIds = $meetingsList->pluck('id')->map(fn($id) => (int) $id)->all();
            $actionItems = [];
            if ($meetingIds !== []) {
                $closedActions = Support::actionClosed();
                $actionItems = DB::table('meeting_action_items')
                    ->whereIn('meeting_id', $meetingIds)
                    ->select([
                        'meeting_id',
                        'status',
                    ])
                    ->get()
                    ->groupBy('meeting_id');
            }

            foreach ($meetingsList as $m) {
                $uid = (int) ($m->organizational_unit_id ?? 0);
                $initDept($uid);
                $deptMetrics[$uid]['meetings_scheduled']++;
                $globalMeetings['scheduled']++;

                if ($m->status === 'completed') {
                    $deptMetrics[$uid]['meetings_held']++;
                    $globalMeetings['held']++;
                } elseif ($m->status === 'cancelled') {
                    $deptMetrics[$uid]['meetings_cancelled']++;
                    $globalMeetings['cancelled']++;
                }

                $mActions = $actionItems->get($m->id) ?? collect();
                $closedActions = Support::actionClosed();
                foreach ($mActions as $act) {
                    $deptMetrics[$uid]['action_items_total']++;
                    $globalMeetings['actions_total']++;
                    if (in_array($act->status, $closedActions, true)) {
                        $deptMetrics[$uid]['action_items_done']++;
                        $globalMeetings['actions_done']++;
                    } else {
                        $deptMetrics[$uid]['action_items_pending']++;
                        $globalMeetings['actions_pending']++;
                    }
                }
            }
        }

        // Filter active departments (at least one activity)
        $activeDepts = array_filter($deptMetrics, function (array $m): bool {
            return ($m['tasks_due'] + $m['tasks_done'] + $m['tasks_overdue'] + $m['tasks_blocked'] +
                $m['tickets_opened'] + $m['tickets_resolved'] + $m['tickets_open'] +
                $m['commitments_planned'] + $m['meetings_scheduled'] + $m['meetings_held']) > 0;
        });

        uasort($activeDepts, fn($a, $b) => strcasecmp($a['name'], $b['name']));

        // ==========================================
        // 6. EXACTLY THREE COMPACT SUMMARY CARDS
        // ==========================================
        $activeCount = count($activeDepts);
        $totalPlanned = $globalCommitments['planned'];
        $totalDelivered = $globalCommitments['delivered'];
        $deliveryRatePct = $totalPlanned > 0 ? Support::pct($totalDelivered, $totalPlanned) : '—';
        $deliveryTone = $totalPlanned > 0
            ? ($totalDelivered / $totalPlanned >= 0.8 ? 'good' : ($totalDelivered / $totalPlanned < 0.6 ? 'bad' : 'warn'))
            : 'neutral';

        $r->card('Departments with activity', $activeCount, 'Active departments during selected week', $activeCount > 0 ? 'good' : 'neutral');
        $r->card('Weekly commitment delivery', $deliveryRatePct, $totalDelivered . ' of ' . $totalPlanned . ' commitments delivered', $deliveryTone);
        $r->card('Meetings held', $globalMeetings['held'], 'Concluded alignments during week', 'neutral');

        // ==========================================
        // 7. WEEKLY OPERATIONAL OVERVIEW TABLES
        // ==========================================
        if ($user->can('tasks.view')) {
            $taskCompRate = ($globalTasks['due'] + $globalTasks['done']) > 0
                ? round(($globalTasks['done'] / ($globalTasks['due'] + $globalTasks['done'])) * 100, 1) . '%'
                : ($globalTasks['done'] > 0 ? '100%' : '—');
            $taskOnTimeRate = $globalTasks['done'] > 0
                ? round(($globalTasks['on_time'] / $globalTasks['done']) * 100, 1) . '%'
                : '—';
            $taskLateRate = $globalTasks['done'] > 0
                ? round(($globalTasks['late'] / $globalTasks['done']) * 100, 1) . '%'
                : '—';

            $r->section('Weekly tasks overview', [
                'metric' => 'Task Operational Metric',
                'count' => 'Total Tasks',
                'rate' => 'Rate / Percentage',
                'notes' => 'Operational Status',
            ], [
                [
                    'metric' => 'Tasks due during week',
                    'count' => $globalTasks['due'],
                    'rate' => '100% of planned',
                    'notes' => 'Scheduled deadline within ' . $from . ' – ' . $to,
                ],
                [
                    'metric' => 'Tasks completed during week',
                    'count' => $globalTasks['done'],
                    'rate' => $taskCompRate . ' of due/done',
                    'notes' => 'Finished and closed during reporting period',
                ],
                [
                    'metric' => 'Tasks completed on-time',
                    'count' => $globalTasks['on_time'],
                    'rate' => $taskOnTimeRate . ' of completed',
                    'notes' => 'Finished on or before target deadline',
                ],
                [
                    'metric' => 'Tasks completed late',
                    'count' => $globalTasks['late'],
                    'rate' => $taskLateRate . ' of completed',
                    'notes' => 'Finished after due date',
                ],
                [
                    'metric' => 'Tasks in progress',
                    'count' => $globalTasks['in_progress'],
                    'rate' => 'Active workload',
                    'notes' => 'Currently being executed by staff',
                ],
                [
                    'metric' => 'Tasks pending / backlog',
                    'count' => $globalTasks['pending'],
                    'rate' => 'Queued workload',
                    'notes' => 'Awaiting initiation or assignment',
                ],
                [
                    'metric' => 'Currently overdue tasks',
                    'count' => $globalTasks['overdue'],
                    'rate' => 'Backlog risk',
                    'notes' => 'Open tasks past target deadline as of today',
                ],
                [
                    'metric' => 'Currently blocked tasks',
                    'count' => $globalTasks['blocked'],
                    'rate' => 'Execution blocked',
                    'notes' => 'Work halted by blockers or dependencies',
                ],
            ], 'Summary of task volume, completion discipline, and overdue workload for the week.');
        }

        if ($user->can('tickets.view')) {
            $r->section('Weekly tickets & service desk overview', [
                'metric' => 'Ticket Metric',
                'count' => 'Total Tickets',
                'status' => 'Queue / Flow Type',
                'notes' => 'SLA / Operational Note',
            ], [
                [
                    'metric' => 'Tickets opened during week',
                    'count' => $globalTickets['opened'],
                    'status' => 'Inbound flow',
                    'notes' => 'New incidents, requests, or bug reports',
                ],
                [
                    'metric' => 'Tickets resolved during week',
                    'count' => $globalTickets['resolved'],
                    'status' => 'Throughput',
                    'notes' => 'Closed or resolved by agents during period',
                ],
                [
                    'metric' => 'Current open ticket backlog',
                    'count' => $globalTickets['open'],
                    'status' => 'Active backlog',
                    'notes' => 'Total unresolved tickets remaining in queue',
                ],
                [
                    'metric' => 'High-priority tickets open',
                    'count' => $globalTickets['high'],
                    'status' => 'High / Urgent',
                    'notes' => 'Elevated operational impact',
                ],
                [
                    'metric' => 'Critical tickets open',
                    'count' => $globalTickets['critical'],
                    'status' => 'Critical priority',
                    'notes' => 'Severity 1 / system-critical tickets',
                ],
                [
                    'metric' => 'Tickets near SLA deadline',
                    'count' => $globalTickets['near_sla'],
                    'status' => 'Approaching breach',
                    'notes' => 'Warning state or resolution due in <24h',
                ],
                [
                    'metric' => 'SLA-breached tickets',
                    'count' => $globalTickets['breached'],
                    'status' => 'Breached',
                    'notes' => 'Tickets that failed SLA compliance thresholds',
                ],
            ], 'Service desk ticket intake, resolution pace, backlog, and SLA compliance overview.');
        }

        // ==========================================
        // 8. MAIN DEPARTMENT PERFORMANCE COMPARISON
        // ==========================================
        $comparisonRows = [];
        $attentionItems = [];
        $chartTaskDone = [];
        $chartTaskVsOverdue = [];
        $chartTickets = [];
        $chartCommitmentRate = [];

        foreach ($activeDepts as $uid => $m) {
            $deptName = $m['name'];
            $deptLink = $canSeeUnits && $uid > 0 ? Support::link($deptName, '/organizational-units/' . $uid) : $deptName;

            $tasksDue = (int) $m['tasks_due'];
            $tasksDone = (int) $m['tasks_done'];
            $tasksOverdue = (int) $m['tasks_overdue'];
            $tasksBlocked = (int) $m['tasks_blocked'];
            $tCompRate = ($tasksDue + $tasksDone) > 0 ? round(($tasksDone / ($tasksDue + $tasksDone)) * 100, 1) . '%' : ($tasksDone > 0 ? '100%' : '—');

            $cPlanned = (int) $m['commitments_planned'];
            $cDelivered = (int) $m['commitments_delivered'];
            $cMissed = (int) $m['commitments_missed'];
            $cRate = $cPlanned > 0 ? round(($cDelivered / $cPlanned) * 100, 1) : null;
            $cRateStr = $cRate !== null ? $cRate . '%' : '—';

            $comparisonRows[] = [
                'unit' => $deptLink,
                'tasks_due' => $tasksDue,
                'tasks_done' => $tasksDone,
                'task_completion_rate' => $tCompRate,
                'tasks_overdue' => $tasksOverdue,
                'tasks_blocked' => $tasksBlocked,
                'tickets_opened' => (int) $m['tickets_opened'],
                'tickets_resolved' => (int) $m['tickets_resolved'],
                'tickets_open' => (int) $m['tickets_open'],
                'high_priority_tickets' => (int) $m['tickets_high'],
                'commitments_planned' => $cPlanned,
                'commitments_delivered' => $cDelivered,
                'commitments_missed' => $cMissed,
                'commitment_rate' => $cRateStr,
                'meetings_held' => (int) $m['meetings_held'],
            ];

            // Chart data points
            if ($tasksDone > 0) {
                $chartTaskDone[] = ['key' => (string) $uid, 'label' => $deptName, 'value' => $tasksDone];
            }
            if ($tasksDue > 0 || $tasksOverdue > 0 || $tasksDone > 0) {
                $chartTaskVsOverdue[] = [
                    'key' => (string) $uid,
                    'label' => $deptName,
                    'planned' => $tasksDone,
                    'delivered' => $tasksOverdue,
                ];
            }
            if ($m['tickets_opened'] > 0 || $m['tickets_resolved'] > 0) {
                $chartTickets[] = [
                    'key' => (string) $uid,
                    'label' => $deptName,
                    'planned' => (int) $m['tickets_opened'],
                    'delivered' => (int) $m['tickets_resolved'],
                ];
            }
            if ($cRate !== null) {
                $chartCommitmentRate[] = ['key' => (string) $uid, 'label' => $deptName, 'value' => $cRate];
            }

            // Detect Attention Items
            if ($tasksOverdue >= 5) {
                $attentionItems[] = [
                    'department' => $deptName,
                    'issue' => 'Significant overdue task backlog',
                    'affected' => $tasksOverdue . ' overdue tasks',
                    'severity' => 'High',
                    'action_link' => Support::link('Inspect Overdue Tasks', '/reports/overdue-work?unit_id=' . $uid),
                ];
            }

            if ($tasksBlocked > 0) {
                $attentionItems[] = [
                    'department' => $deptName,
                    'issue' => 'Tasks currently blocked by dependencies',
                    'affected' => $tasksBlocked . ' blocked tasks',
                    'severity' => 'Medium',
                    'action_link' => Support::link('View Blocked Work', '/tasks?unit_id=' . $uid . '&status=blocked'),
                ];
            }

            if ($cPlanned >= 3 && $cRate !== null && $cRate < 60) {
                $attentionItems[] = [
                    'department' => $deptName,
                    'issue' => 'Low weekly commitment fulfillment rate',
                    'affected' => $cRateStr . ' (' . $cDelivered . ' of ' . $cPlanned . ' delivered)',
                    'severity' => 'High',
                    'action_link' => Support::link('Review Weekly Plans', '/weekly-plans?unit_id=' . $uid),
                ];
            }

            if ($m['tickets_breached'] > 0) {
                $attentionItems[] = [
                    'department' => $deptName,
                    'issue' => 'Tickets in breach of SLA deadlines',
                    'affected' => $m['tickets_breached'] . ' breached tickets',
                    'severity' => 'Critical',
                    'action_link' => Support::link('Review Service Desk', '/tickets?unit_id=' . $uid . '&sla_breached=1'),
                ];
            }

            if ($m['action_items_pending'] >= 5) {
                $attentionItems[] = [
                    'department' => $deptName,
                    'issue' => 'Accumulated outstanding meeting action items',
                    'affected' => $m['action_items_pending'] . ' pending items',
                    'severity' => 'Medium',
                    'action_link' => Support::link('Review Action Items', '/reports/meeting-actions?unit_id=' . $uid),
                ];
            }
        }

        $r->section('Department performance comparison', [
            'unit' => 'Department',
            'tasks_due' => 'Tasks Due',
            'tasks_done' => 'Tasks Done',
            'task_completion_rate' => 'Task Completion',
            'tasks_overdue' => 'Overdue',
            'tasks_blocked' => 'Blocked',
            'tickets_opened' => 'Tickets Opened',
            'tickets_resolved' => 'Tickets Resolved',
            'tickets_open' => 'Open Backlog',
            'high_priority_tickets' => 'High Priority',
            'commitments_planned' => 'Planned Commitments',
            'commitments_delivered' => 'Delivered Commitments',
            'commitments_missed' => 'Missed Commitments',
            'commitment_rate' => 'Commitment Delivery %',
            'meetings_held' => 'Meetings Held',
        ], $comparisonRows, 'Comprehensive cross-department operational comparison. Overdue tasks and open ticket backlog are as of today.');

        // ==========================================
        // 9. WEEKLY COMMITMENT PERFORMANCE SECTION
        // ==========================================
        if ($user->can('weekly_plans.view')) {
            $commitmentRows = [];
            foreach ($activeDepts as $uid => $m) {
                $cPlanned = (int) $m['commitments_planned'];
                $cDelivered = (int) $m['commitments_delivered'];
                $cCarried = (int) $m['commitments_carried'];
                $cMissed = (int) $m['commitments_missed'];
                $plansCount = (int) $m['plans_count'];

                if ($cPlanned === 0 && $cDelivered === 0) {
                    continue;
                }

                $dRate = $cPlanned > 0 ? round(($cDelivered / $cPlanned) * 100, 1) . '%' : '—';
                $cRate = $cPlanned > 0 ? round(($cCarried / $cPlanned) * 100, 1) . '%' : '—';

                $deptLink = $canSeeUnits && $uid > 0 ? Support::link($m['name'], '/organizational-units/' . $uid) : $m['name'];

                $commitmentRows[] = [
                    'department' => $deptLink,
                    'weeks_evaluated' => $plansCount > 0 ? $plansCount . ' plan(s)' : '1 week',
                    'planned' => $cPlanned,
                    'delivered' => $cDelivered,
                    'carried' => $cCarried,
                    'missed' => $cMissed,
                    'delivery_rate' => $dRate,
                    'carry_over_rate' => $cRate,
                    'chronic_carry' => $cCarried > 0 ? $cCarried . ' items' : '0',
                ];
            }

            $r->section('Weekly commitment performance by department', [
                'department' => 'Department',
                'weeks_evaluated' => 'Plans Evaluated',
                'planned' => 'Planned Commitments',
                'delivered' => 'Delivered',
                'carried' => 'Carried Over',
                'missed' => 'Missed',
                'delivery_rate' => 'Delivery Rate',
                'carry_over_rate' => 'Carry-Over Rate',
                'chronic_carry' => 'Chronic Carry-Over',
            ], $commitmentRows, 'Sprint and weekly plan execution discipline and carry-over trend across departments.');
        }

        // ==========================================
        // 10. DEPARTMENT TASK PERFORMANCE SECTION
        // ==========================================
        if ($user->can('tasks.view')) {
            $taskRows = [];
            foreach ($activeDepts as $uid => $m) {
                $due = (int) $m['tasks_due'];
                $done = (int) $m['tasks_done'];
                $onTime = (int) $m['tasks_on_time'];
                $late = (int) $m['tasks_late'];
                $overdue = (int) $m['tasks_overdue'];
                $blocked = (int) $m['tasks_blocked'];
                $pending = (int) $m['tasks_pending'];

                if ($due === 0 && $done === 0 && $overdue === 0) {
                    continue;
                }

                $cRate = ($due + $done) > 0 ? round(($done / ($due + $done)) * 100, 1) . '%' : ($done > 0 ? '100%' : '—');
                $otRate = $done > 0 ? round(($onTime / $done) * 100, 1) . '%' : '—';
                $deptLink = $canSeeUnits && $uid > 0 ? Support::link($m['name'], '/organizational-units/' . $uid) : $m['name'];

                $taskRows[] = [
                    'department' => $deptLink,
                    'total_tasks' => $due,
                    'completed' => $done,
                    'completed_on_time' => $onTime,
                    'completed_late' => $late,
                    'overdue' => $overdue,
                    'blocked' => $blocked,
                    'pending' => $pending,
                    'completion_rate' => $cRate,
                    'on_time_rate' => $otRate,
                ];
            }

            $r->section('Department task completion and timeliness', [
                'department' => 'Department',
                'total_tasks' => 'Tasks Due',
                'completed' => 'Completed',
                'completed_on_time' => 'On-Time',
                'completed_late' => 'Completed Late',
                'overdue' => 'Overdue',
                'blocked' => 'Blocked',
                'pending' => 'Pending',
                'completion_rate' => 'Completion Rate',
                'on_time_rate' => 'On-Time Rate',
            ], $taskRows, 'Detailed task completion rates and timeliness comparison per organizational unit.');
        }

        // ==========================================
        // 11. DEPARTMENT TICKET PERFORMANCE SECTION
        // ==========================================
        if ($user->can('tickets.view')) {
            $ticketRows = [];
            foreach ($activeDepts as $uid => $m) {
                $opened = (int) $m['tickets_opened'];
                $resolved = (int) $m['tickets_resolved'];
                $openNow = (int) $m['tickets_open'];
                $high = (int) $m['tickets_high'];
                $critical = (int) $m['tickets_critical'];
                $respMet = (int) $m['tickets_response_met'];
                $resMet = (int) $m['tickets_resolution_met'];
                $breached = (int) $m['tickets_breached'];

                if ($opened === 0 && $resolved === 0 && $openNow === 0) {
                    continue;
                }

                $respRate = $opened > 0 ? round(($respMet / $opened) * 100) . '%' : '—';
                $resRate = $resolved > 0 ? round(($resMet / $resolved) * 100) . '%' : '—';
                $deptLink = $canSeeUnits && $uid > 0 ? Support::link($m['name'], '/organizational-units/' . $uid) : $m['name'];

                $ticketRows[] = [
                    'department' => $deptLink,
                    'opened' => $opened,
                    'resolved' => $resolved,
                    'open_backlog' => $openNow,
                    'high_priority' => $high,
                    'critical' => $critical,
                    'response_sla_met' => $respRate,
                    'resolution_sla_met' => $resRate,
                    'sla_breaches' => $breached,
                ];
            }

            $r->section('Department service desk & ticket SLA performance', [
                'department' => 'Department',
                'opened' => 'Tickets Opened',
                'resolved' => 'Tickets Resolved',
                'open_backlog' => 'Open Backlog',
                'high_priority' => 'High Priority',
                'critical' => 'Critical',
                'response_sla_met' => 'Response SLA Met',
                'resolution_sla_met' => 'Resolution SLA Met',
                'sla_breaches' => 'SLA Breaches',
            ], $ticketRows, 'Service desk intake, resolution velocity, open backlog, and SLA attainment per department.');
        }

        // ==========================================
        // 12. MEETING PERFORMANCE SECTION
        // ==========================================
        if ($user->can('meetings.view')) {
            $meetingRows = [];
            foreach ($activeDepts as $uid => $m) {
                $sched = (int) $m['meetings_scheduled'];
                $held = (int) $m['meetings_held'];
                $cancelled = (int) $m['meetings_cancelled'];
                $actionsTotal = (int) $m['action_items_total'];
                $actionsDone = (int) $m['action_items_done'];
                $actionsPending = (int) $m['action_items_pending'];

                if ($sched === 0 && $held === 0 && $actionsTotal === 0) {
                    continue;
                }

                $deptLink = $canSeeUnits && $uid > 0 ? Support::link($m['name'], '/organizational-units/' . $uid) : $m['name'];

                $meetingRows[] = [
                    'department' => $deptLink,
                    'scheduled' => $sched,
                    'held' => $held,
                    'cancelled' => $cancelled,
                    'action_items_total' => $actionsTotal,
                    'action_items_completed' => $actionsDone,
                    'action_items_pending' => $actionsPending,
                ];
            }

            $r->section('Department meeting execution & action items', [
                'department' => 'Department',
                'scheduled' => 'Meetings Scheduled',
                'held' => 'Meetings Held',
                'cancelled' => 'Cancelled',
                'action_items_total' => 'Action Items Total',
                'action_items_completed' => 'Completed Actions',
                'action_items_pending' => 'Pending Actions',
            ], $meetingRows, 'Meetings held, cancellation rates, and action item follow-through by department.');
        }

        // ==========================================
        // 13. CHARTS (4 Clean, Focused Charts)
        // ==========================================
        if ($chartTaskDone !== []) {
            $r->chart('Tasks completed by department', $chartTaskDone, 'bar');
        }

        if ($chartTaskVsOverdue !== []) {
            $r->groupedChart('Tasks completed vs overdue backlog by department', $chartTaskVsOverdue, ['Completed in Week', 'Overdue Backlog']);
        }

        if ($chartTickets !== []) {
            $r->groupedChart('Tickets opened vs resolved by department', $chartTickets, ['Opened in Week', 'Resolved in Week']);
        }

        if ($chartCommitmentRate !== []) {
            $r->chart('Weekly commitment delivery by department (%)', $chartCommitmentRate, 'bar', '%');
        }

        // ==========================================
        // 14. DEPARTMENTS REQUIRING ATTENTION
        // ==========================================
        if ($attentionItems !== []) {
            $r->section('Departments requiring operational attention', [
                'department' => 'Department',
                'issue' => 'Issue Description',
                'affected' => 'Affected Count',
                'severity' => 'Severity',
                'action_link' => 'Action Link',
            ], $attentionItems, 'Departments identified with delivery delays, overdue backlog, SLA breaches, or execution blockers.');
        }

        if (!$r->hasContent()) {
            $r->note('Your role does not include access to any module covered by this report.');
        } else {
            $r->note('Reporting period: ' . $from . ' – ' . $to . '. Overdue tasks and open ticket backlog are active snapshots as of today (' . $today . ').');
        }

        return $r;
    }
}
