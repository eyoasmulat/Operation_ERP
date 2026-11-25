<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WeeklyProjectReport extends Report
{
    public function key(): string
    {
        return 'weekly-project';
    }

    public function title(): string
    {
        return 'Weekly project report';
    }

    public function description(): string
    {
        return 'Every live project for the week: progress, overdue work, milestones, tickets, risks and schedule slip.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function requires(): array
    {
        return ['projects.view'];
    }

    public function filters(): array
    {
        return ['period', 'unit', 'project', 'user', 'project_status'];
    }

    public function defaultPreset(): string
    {
        return 'this_week';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $user = $ctx->user;
        $today = $ctx->todayDate();
        $hasPeriod = $ctx->hasPeriod();
        $from = $ctx->fromDate() ?? $today;
        $to = $ctx->toDate() ?? $today;

        $projectsQuery = $q->projects();

        if ($ctx->projectStatus !== null) {
            $projectsQuery->where('projects.status', $ctx->projectStatus);
        } else {
            $projectsQuery->whereNotIn('projects.status', ['cancelled', 'draft']);
        }

        if ($hasPeriod) {
            $projectsQuery->where(function ($w) use ($from, $to, $ctx): void {
                $w->where(function ($active) use ($from, $to): void {
                    $active->where(function ($s) use ($to): void {
                        $s->whereNull('projects.start_date')
                            ->orWhere('projects.start_date', '<=', $to);
                    })->where(function ($e) use ($from): void {
                        $e->whereNull('projects.actual_end_date')
                            ->orWhere('projects.actual_end_date', '>=', $from);
                    });
                })->orWhereExists(function ($taskQ) use ($ctx): void {
                    $taskQ->select(DB::raw(1))->from('tasks')
                        ->whereColumn('tasks.project_id', 'projects.id')
                        ->where('tasks.completed_at', '>=', $ctx->fromTs())
                        ->where('tasks.completed_at', '<=', $ctx->toTs());
                });
            });
        }

        $projects = $projectsQuery
            ->select([
                'projects.id',
                'projects.project_number',
                'projects.name',
                'projects.status',
                'projects.organizational_unit_id',
                'projects.owner_user_id',
                'projects.lead_user_id',
                'projects.start_date',
                'projects.planned_end_date',
                'projects.original_planned_end_date',
                'projects.actual_end_date',
                'projects.priority',
            ])
            ->orderBy('projects.project_number')
            ->limit($ctx->limit + 1)
            ->get();

        $truncated = $projects->count() > $ctx->limit;
        $projects = $projects->take($ctx->limit);
        $ids = $projects->pluck('id')->map(fn($id) => (int) $id)->all();

        $r = ReportResult::make();

        if ($ids === []) {
            $r->card('Projects in report', 0, 'No projects in scope for the selected criteria', 'neutral')
                ->card('Projects at risk', 0, 'No projects evaluated as at risk', 'good')
                ->card('Tasks completed in period', 0, 'No tasks delivered during this period', 'neutral')
                ->card('Overdue tasks', 0, 'No overdue tasks recorded', 'good')
                ->card('Overdue milestones', 0, 'No overdue milestones', 'good');

            $r->section('Projects', [
                'project' => 'Project',
                'unit' => 'Department',
                'status' => 'Status',
                'lead' => 'Lead',
                'health' => 'Health',
                'progress' => 'Progress',
                'tasks' => 'Tasks done',
                'done_period' => 'Done in period',
                'overdue' => 'Overdue',
                'blocked' => 'Blocked',
                'milestones' => 'Milestones',
                'milestones_overdue' => 'Milestones late',
                'tickets' => 'Open tickets',
                'risks' => 'High risks',
                'scope' => 'Scope changes pending',
                'planned_end' => 'Planned end',
                'slip' => 'Slip (days)',
            ], [], 'No projects found matching the active filters.', false);

            $r->note('Reporting period: ' . $from . ' – ' . $to . '. No active or recently completed projects were found.');

            return $r;
        }

        $canViewTasks = $user->can('tasks.view');
        $canViewTickets = $user->can('tickets.view');

        $taskStats = $this->taskStats($ctx, $ids, $canViewTasks);
        $prevDonePeriod = $this->prevPeriodTasksDone($ctx, $ids, $canViewTasks);
        $milestoneData = $this->milestoneData($ctx, $ids, $today);
        $milestoneStats = $milestoneData['stats'];
        $tickets = $canViewTickets ? $this->ticketStats($ctx, $ids) : null;
        $riskData = $this->riskData($ctx, $ids, $today);
        $riskStats = $riskData['stats'];
        $scopeData = $this->scopeData($ctx, $ids);
        $scopeStats = $scopeData['stats'];

        $userLookupIds = $projects->flatMap(fn($p) => [$p->lead_user_id ?: $p->owner_user_id])
            ->merge($riskData['user_ids'])
            ->merge($scopeData['user_ids']);

        if ($canViewTasks) {
            $taskDelayData = $this->taskDelayData($ctx, $ids, $today);
            $userLookupIds = $userLookupIds->merge($taskDelayData['user_ids']);
        } else {
            $taskDelayData = ['rows' => [], 'user_ids' => []];
        }

        $people = Support::userNames($userLookupIds->unique()->filter()->values()->all());
        $units = Support::unitNames($projects->pluck('organizational_unit_id')->unique()->filter()->values()->all());

        $rows = [];
        $totals = ['at_risk' => 0, 'done_period' => 0, 'overdue' => 0, 'milestones_overdue' => 0];

        $chartStatusCounts = [];
        $chartHealthCounts = ['On track' => 0, 'Watch' => 0, 'At risk' => 0, 'On hold' => 0, 'Completed' => 0];
        $chartProjectTasks = [];
        $chartProjectSlips = [];
        $attentionItems = [];

        $projectLookup = $projects->keyBy(fn($p) => (int) $p->id);

        foreach ($projects as $p) {
            $id = (int) $p->id;
            $t = $taskStats?->get($id);
            $m = $milestoneStats->get($id);
            $k = $tickets?->get($id);
            $s = $riskStats->get($id);
            $c = $scopeStats->get($id);

            $doneCount = (int) ($t->done ?? 0);
            $totalCount = (int) ($t->total ?? 0);
            $donePeriodCount = (int) ($t->done_period ?? 0);
            $overdue = (int) ($t->overdue ?? 0);
            $blocked = (int) ($t->blocked ?? 0);
            $milestonesDone = (int) ($m->done ?? 0);
            $milestonesTotal = (int) ($m->total ?? 0);
            $milestonesOverdue = (int) ($m->overdue ?? 0);
            $highRisks = (int) ($s->high ?? 0);
            $highTickets = (int) ($k->high ?? 0);
            $pendingScope = (int) ($c->pending ?? 0);
            $pastEnd = $p->planned_end_date !== null && $p->planned_end_date < $today && $p->status !== 'completed';

            $health = match (true) {
                $p->status === 'completed' => 'Completed',
                $p->status === 'on_hold' => 'On hold',
                $p->status === 'at_risk', $milestonesOverdue > 0, $pastEnd, $highRisks > 0 => 'At risk',
                $overdue > 0, $blocked > 0, $highTickets > 0, $pendingScope > 0 => 'Watch',
                default => 'On track',
            };

            if ($health === 'At risk') {
                $totals['at_risk']++;
            }

            $totals['done_period'] += $donePeriodCount;
            $totals['overdue'] += $overdue;
            $totals['milestones_overdue'] += $milestonesOverdue;

            $chartHealthCounts[$health] = ($chartHealthCounts[$health] ?? 0) + 1;
            $statusKey = $p->status ?: 'draft';
            $chartStatusCounts[$statusKey] = ($chartStatusCounts[$statusKey] ?? 0) + 1;

            $weight = (float) ($t->weight_total ?? 0);
            $progressPct = $weight > 0
                ? round((float) $t->weight_done / $weight * 100)
                : ($totalCount > 0 ? round($doneCount / $totalCount * 100) : 0);

            $origEnd = $p->original_planned_end_date ?? $p->planned_end_date;
            $effectiveEnd = $p->status === 'completed' && $p->actual_end_date ? $p->actual_end_date : $p->planned_end_date;
            $slip = Support::days($origEnd, $effectiveEnd);

            if ($slip !== null && $slip > 0 && $p->status !== 'completed') {
                $chartProjectSlips[] = [
                    'key' => (string) $p->id,
                    'label' => Str::limit($p->name, 22),
                    'value' => (float) $slip,
                    'tone' => $slip > 14 ? 'bad' : ($slip > 7 ? 'warn' : 'good'),
                ];
            }

            if ($donePeriodCount > 0 || $overdue > 0) {
                $chartProjectTasks[] = [
                    'key' => (string) $p->id,
                    'label' => Str::limit($p->name, 20),
                    'planned' => (float) $donePeriodCount,
                    'delivered' => (float) $overdue,
                ];
            }

            $leadName = $people[(int) ($p->lead_user_id ?: $p->owner_user_id)] ?? '—';
            $projectLink = Support::link($p->project_number . ' · ' . $p->name, '/projects/' . $p->id);

            // Flag projects requiring immediate intervention
            if ($health === 'At risk' || ($slip !== null && $slip > 14) || $milestonesOverdue > 0 || $highRisks > 0 || $blocked > 0) {
                $primaryIssue = match (true) {
                    $highRisks > 0 => $highRisks . ' critical risk(s) identified (score ≥ 15)',
                    $milestonesOverdue > 0 => $milestonesOverdue . ' key milestone(s) overdue',
                    $slip !== null && $slip > 14 => 'Schedule overrun of +' . $slip . ' days past baseline',
                    $blocked > 0 => $blocked . ' task(s) currently blocked',
                    $overdue > 0 => $overdue . ' open task(s) past planned deadline',
                    default => 'Project status flagged as at risk',
                };

                $severity = ($health === 'At risk' || ($slip !== null && $slip > 14) || $highRisks > 0) ? 'Critical' : 'High';

                $recommendedAction = match (true) {
                    $highRisks > 0 => 'Execute risk contingency plan and update mitigation ownership',
                    $milestonesOverdue > 0 => 'Reassess milestone dependencies and expedite critical path tasks',
                    $slip !== null && $slip > 14 => 'Review project schedule baseline or consider scope descoping',
                    $blocked > 0 => 'Conduct immediate blocker triage meeting with task owners',
                    default => 'Review backlog priorities and schedule with project lead',
                };

                $attentionItems[] = [
                    'project' => $projectLink,
                    'primary_issue' => $primaryIssue,
                    'lead' => $leadName,
                    'severity' => $severity,
                    'recommended_action' => $recommendedAction,
                ];
            }

            $rows[] = [
                '_order' => ['At risk' => 0, 'Watch' => 1, 'On hold' => 2, 'On track' => 3, 'Completed' => 4][$health],
                'project' => $projectLink,
                'unit' => $units[(int) $p->organizational_unit_id] ?? '—',
                'status' => Support::statusLabel('project', $p->status),
                'lead' => $leadName,
                'health' => $health,
                'progress' => $totalCount > 0 || $weight > 0 ? $progressPct . '%' : '0%',
                'tasks' => $t ? ($doneCount . ' / ' . $totalCount) : '—',
                'done_period' => $t ? $donePeriodCount : '—',
                'overdue' => $t ? $overdue : '—',
                'blocked' => $t ? $blocked : '—',
                'milestones' => $m ? ($milestonesDone . ' / ' . $milestonesTotal) : '—',
                'milestones_overdue' => $m ? $milestonesOverdue : '—',
                'tickets' => $k ? (int) $k->open_tickets : ($tickets === null ? '—' : 0),
                'risks' => $highRisks,
                'scope' => $pendingScope,
                'planned_end' => Support::date($p->planned_end_date),
                'slip' => $slip === null ? '—' : ($slip > 0 ? '+' . $slip : (string) $slip),
            ];
        }

        usort($rows, fn(array $a, array $b) => [$a['_order'], $a['project']['text']] <=> [$b['_order'], $b['project']['text']]);
        $rows = array_map(function (array $row): array {
            unset($row['_order']);

            return $row;
        }, $rows);

        // Calculate comparison for tasks completed in period
        $compDonePeriod = $hasPeriod ? $this->comparison($totals['done_period'], $prevDonePeriod) : null;

        // KPI CARDS: Strictly the 5 requested compact KPI cards
        $r->card(
            'Projects in report',
            count($rows),
            'Active projects in scope for the reporting period',
            'neutral'
        );

        $r->card(
            'Projects at risk',
            $totals['at_risk'],
            'Schedule slip, late milestones, or risk score ≥ 15',
            $totals['at_risk'] > 0 ? 'bad' : 'good'
        );

        $r->card(
            'Tasks completed in period',
            $totals['done_period'],
            'Tasks marked completed during this reporting period',
            'good',
            $compDonePeriod
        );

        $r->card(
            'Overdue tasks',
            $totals['overdue'],
            'Open task backlog past planned deadline',
            $totals['overdue'] > 0 ? 'warn' : 'good'
        );

        $r->card(
            'Overdue milestones',
            $totals['milestones_overdue'],
            'Key deliverables with breached target completion dates',
            $totals['milestones_overdue'] > 0 ? 'bad' : 'good'
        );

        // ==========================================
        // 1. MAIN PROJECT PERFORMANCE TABLE (17 COLUMNS)
        // ==========================================
        $r->section('Projects', [
            'project' => 'Project',
            'unit' => 'Department',
            'status' => 'Status',
            'lead' => 'Project Lead',
            'health' => 'Health',
            'progress' => 'Progress',
            'tasks' => 'Tasks Done / Total',
            'done_period' => 'Tasks Done in Period',
            'overdue' => 'Overdue Tasks',
            'blocked' => 'Blocked Tasks',
            'milestones' => 'Milestones Done / Total',
            'milestones_overdue' => 'Overdue Milestones',
            'tickets' => 'Open Tickets',
            'risks' => 'High Risks',
            'scope' => 'Pending Scope Changes',
            'planned_end' => 'Planned End Date',
            'slip' => 'Schedule Slip (Days)',
        ], $rows, 'Progress is the weighted completion rate of tasks. Slip calculates planned end date against the original schedule. Sorted by health urgency.', $truncated);

        // ==========================================
        // 2. MILESTONE PROGRESS AND SCHEDULE HEALTH
        // ==========================================
        $milestoneRows = [];
        foreach ($milestoneData['raw'] as $ms) {
            $p = $projectLookup->get((int) $ms->project_id);
            if (!$p) {
                continue;
            }

            $isDone = $ms->status === 'completed';
            $isCancelled = $ms->status === 'cancelled';
            $isOverdue = !$isDone && !$isCancelled && $ms->due_date !== null && $ms->due_date < $today;

            $variance = '—';
            if ($ms->due_date !== null) {
                if ($isDone && $ms->completed_at !== null) {
                    $completedDate = substr((string) $ms->completed_at, 0, 10);
                    $diff = Support::days($ms->due_date, $completedDate);
                    $variance = $diff !== null && $diff > 0 ? '+' . $diff . 'd late' : 'On time';
                } elseif (!$isDone && !$isCancelled) {
                    $diff = Support::days($ms->due_date, $today);
                    if ($diff !== null) {
                        $variance = $diff > 0 ? '+' . $diff . 'd late' : abs($diff) . 'd remaining';
                    }
                }
            }

            $milestoneRows[] = [
                'project' => Support::link($p->project_number . ' · ' . $p->name, '/projects/' . $p->id),
                'milestone' => (string) $ms->title,
                'status' => Support::statusLabel('milestone', $ms->status),
                'due_date' => Support::date($ms->due_date),
                'completed_at' => Support::date($ms->completed_at),
                'overdue' => $isOverdue ? 'Yes' : 'No',
                'days_variance' => $variance,
            ];
        }

        if ($milestoneRows !== []) {
            $r->section('Milestone progress and schedule status', [
                'project' => 'Project',
                'milestone' => 'Milestone',
                'status' => 'Status',
                'due_date' => 'Target Date',
                'completed_at' => 'Completed Date',
                'overdue' => 'Overdue',
                'days_variance' => 'Schedule Variance',
            ], $milestoneRows, 'Key project milestones, target due dates, delivery variance, and milestone delays.');
        }

        // ==========================================
        // 3. PROJECT RISK REGISTER AND MITIGATIONS
        // ==========================================
        $riskRows = [];
        foreach ($riskData['raw'] as $rk) {
            $p = $projectLookup->get((int) $rk->project_id);
            if (!$p) {
                continue;
            }

            $score = ((int) $rk->probability) * ((int) $rk->impact);
            $isResolved = in_array($rk->status, Support::riskClosed(), true);
            $isOverdue = !$isResolved && $rk->target_resolution_date !== null && $rk->target_resolution_date < $today;
            $severity = $score >= 15 ? 'Critical' : ($score >= 8 ? 'Medium' : 'Low');

            $riskRows[] = [
                'project' => Support::link($p->project_number . ' · ' . $p->name, '/projects/' . $p->id),
                'risk' => (string) $rk->title,
                'category' => Support::humanize($rk->category),
                'probability' => (int) $rk->probability,
                'impact' => (int) $rk->impact,
                'score' => $score,
                'severity' => $severity,
                'status' => Support::statusLabel('risk', $rk->status),
                'target_date' => Support::date($rk->target_resolution_date),
                'mitigation_overdue' => $isOverdue ? 'Yes' : 'No',
                'owner' => $people[(int) $rk->owner_user_id] ?? '—',
            ];
        }

        if ($riskRows !== []) {
            $r->section('Project risk register and mitigations', [
                'project' => 'Project',
                'risk' => 'Risk Title',
                'category' => 'Category',
                'probability' => 'Probability (1-5)',
                'impact' => 'Impact (1-5)',
                'score' => 'Risk Score',
                'severity' => 'Severity',
                'status' => 'Status',
                'target_date' => 'Target Mitigation Date',
                'mitigation_overdue' => 'Overdue Mitigation',
                'owner' => 'Risk Owner',
            ], $riskRows, 'Active project risks, exposure scoring (probability × impact), and overdue mitigation targets.');
        }

        // ==========================================
        // 4. PROJECT SCOPE CHANGES & IMPACT
        // ==========================================
        $scopeRows = [];
        foreach ($scopeData['raw'] as $sc) {
            $p = $projectLookup->get((int) $sc->project_id);
            if (!$p) {
                continue;
            }

            $scopeRows[] = [
                'project' => Support::link($p->project_number . ' · ' . $p->name, '/projects/' . $p->id),
                'change_request' => (string) $sc->title,
                'status' => Support::statusLabel('scope_change', $sc->status),
                'requested_by' => $people[(int) $sc->requested_by] ?? '—',
                'requested_end_date' => Support::date($sc->requested_planned_end_date),
                'schedule_impact' => (string) ($sc->schedule_impact ?: '—'),
                'budget_impact' => (string) ($sc->budget_impact ?: '—'),
                'decided_at' => Support::date($sc->decided_at),
            ];
        }

        if ($scopeRows !== []) {
            $r->section('Project scope change requests and impact', [
                'project' => 'Project',
                'change_request' => 'Change Request',
                'status' => 'Status',
                'requested_by' => 'Requested By',
                'requested_end_date' => 'Requested End Date',
                'schedule_impact' => 'Schedule Impact',
                'budget_impact' => 'Budget Impact',
                'decided_at' => 'Decision Date',
            ], $scopeRows, 'Logged scope change requests, approvals, schedule/budget impact, and scope creep monitoring.');
        }

        // ==========================================
        // 5. TASK DELAY ROOT-CAUSES AND BLOCKERS
        // ==========================================
        $delayRows = [];
        foreach ($taskDelayData['rows'] as $td) {
            $p = $projectLookup->get((int) $td->project_id);
            if (!$p) {
                continue;
            }

            $isOverdue = !in_array($td->status, Support::taskClosed(), true) && $td->due_date !== null && $td->due_date < $today;
            $overdueDays = $isOverdue ? Support::days($td->due_date, $today) : null;
            $taskLink = Support::link($td->task_number . ' · ' . $td->title, '/tasks/' . $td->id);

            $delayRows[] = [
                'project' => Support::link($p->project_number . ' · ' . $p->name, '/projects/' . $p->id),
                'task' => $taskLink,
                'assignee' => $people[(int) $td->assignee_user_id] ?? '—',
                'priority' => Support::humanize($td->priority),
                'status' => Support::statusLabel('task', $td->status),
                'due_date' => Support::date($td->due_date),
                'days_overdue' => $overdueDays !== null && $overdueDays > 0 ? $overdueDays . 'd' : '—',
                'delay_reason' => (string) ($td->delay_reason ?: ($td->status === 'blocked' ? 'Task currently blocked' : 'Overdue task deadline')),
            ];
        }

        if ($delayRows !== []) {
            $r->section('Task delay root-causes and blockers', [
                'project' => 'Project',
                'task' => 'Task',
                'assignee' => 'Assignee',
                'priority' => 'Priority',
                'status' => 'Status',
                'due_date' => 'Due Date',
                'days_overdue' => 'Days Overdue',
                'delay_reason' => 'Delay Reason / Blocker Note',
            ], $delayRows, 'Blocked tasks, schedule impediments, and documented delay root causes across active deliverables.');
        }

        // ==========================================
        // 6. PROJECTS REQUIRING ATTENTION
        // ==========================================
        if ($attentionItems !== []) {
            $r->section('Projects requiring immediate intervention', [
                'project' => 'Project',
                'primary_issue' => 'Primary Issue / Risk',
                'lead' => 'Project Lead',
                'severity' => 'Severity',
                'recommended_action' => 'Recommended Action',
            ], $attentionItems, 'Projects facing critical schedule slippage, breached milestones, open high risks, or execution blockers.');
        }

        // ==========================================
        // 7. ANALYTICS CHARTS (4 Compact Charts)
        // ==========================================
        // Chart 1: Projects by Status (Donut)
        $chartStatusPoints = [];
        foreach ($chartStatusCounts as $st => $cnt) {
            $chartStatusPoints[] = [
                'label' => Support::statusLabel('project', $st),
                'value' => (float) $cnt,
                'tone' => Support::statusTone('project', (string) $st),
            ];
        }
        if ($chartStatusPoints !== []) {
            $r->chart('Projects by status', $chartStatusPoints, 'donut');
        }

        // Chart 2: Project Health Breakdown (Donut)
        $chartHealthPoints = [];
        foreach ($chartHealthCounts as $hl => $cnt) {
            if ($cnt > 0) {
                $chartHealthPoints[] = [
                    'label' => $hl,
                    'value' => (float) $cnt,
                    'tone' => match ($hl) {
                        'On track', 'Completed' => 'good',
                        'Watch' => 'warn',
                        'At risk' => 'bad',
                        default => 'neutral',
                    },
                ];
            }
        }
        if ($chartHealthPoints !== []) {
            $r->chart('Project health breakdown', $chartHealthPoints, 'donut');
        }

        // Chart 3: Tasks Completed vs Overdue Backlog by Project (Grouped)
        if ($chartProjectTasks !== []) {
            usort($chartProjectTasks, fn($a, $b) => ($b['planned'] + $b['delivered']) <=> ($a['planned'] + $a['delivered']));
            $topTaskCharts = array_slice($chartProjectTasks, 0, 8);
            $r->groupedChart('Tasks completed vs overdue backlog by project', $topTaskCharts, ['Completed in Period', 'Overdue Backlog']);
        }

        // Chart 4: Schedule Slip by Project (Bar)
        if ($chartProjectSlips !== []) {
            usort($chartProjectSlips, fn($a, $b) => $b['value'] <=> $a['value']);
            $topSlips = array_slice($chartProjectSlips, 0, 8);
            $r->chart('Schedule slip by project (days)', $topSlips, 'bar', 'days');
        }

        $r->note('Reporting period: ' . $from . ' – ' . $to . '. Project health evaluates status, overdue milestones, schedule slip, and open risks (score ≥ 15). Overdue counts reflect active records as of today (' . $today . ').');

        return $r;
    }

    /** @param  list<int>  $ids */
    private function taskStats(ReportContext $ctx, array $ids, bool $allowed): ?Collection
    {
        if (!$allowed || $ids === []) {
            return $allowed ? collect() : null;
        }

        $closed = Support::in(Support::taskClosed());

        return $this->queries($ctx)->tasks()
            ->whereIn('tasks.project_id', $ids)
            ->where('tasks.status', '<>', 'cancelled')
            ->selectRaw(
                'tasks.project_id as project_id, count(*) as total, '
                . "sum(case when tasks.status = 'completed' then 1 else 0 end) as done, "
                . 'sum(tasks.progress_weight) as weight_total, '
                . "sum(case when tasks.status = 'completed' then tasks.progress_weight else 0 end) as weight_done, "
                . 'sum(case when tasks.completed_at >= ' . Support::q((string) $ctx->fromTs()) . ' and tasks.completed_at <= ' . Support::q((string) $ctx->toTs()) . ' then 1 else 0 end) as done_period, '
                . "sum(case when tasks.status not in ({$closed}) and tasks.due_date < " . Support::q($ctx->todayDate()) . ' then 1 else 0 end) as overdue, '
                . "sum(case when tasks.status = 'blocked' then 1 else 0 end) as blocked"
            )
            ->groupBy('tasks.project_id')
            ->get()
            ->keyBy(fn($row) => (int) $row->project_id);
    }

    /** @param  list<int>  $ids */
    private function prevPeriodTasksDone(ReportContext $ctx, array $ids, bool $allowed): int
    {
        if (!$allowed || $ids === [] || !$ctx->hasPeriod()) {
            return 0;
        }

        $prevPeriod = $ctx->previousPeriod();
        if ($prevPeriod === null) {
            return 0;
        }

        $prevFromTs = $prevPeriod[0]->format('Y-m-d') . ' 00:00:00';
        $prevToTs = $prevPeriod[1]->format('Y-m-d') . ' 23:59:59';

        return (int) $this->queries($ctx)->tasks()
            ->whereIn('tasks.project_id', $ids)
            ->where('tasks.status', 'completed')
            ->where('tasks.completed_at', '>=', $prevFromTs)
            ->where('tasks.completed_at', '<=', $prevToTs)
            ->count();
    }

    /**
     * @param  list<int>  $ids
     * @return array{stats: Collection, raw: Collection}
     */
    private function milestoneData(ReportContext $ctx, array $ids, string $today): array
    {
        if ($ids === []) {
            return ['stats' => collect(), 'raw' => collect()];
        }

        $closed = Support::in(Support::milestoneClosed());

        $raw = $this->queries($ctx)->milestones()
            ->whereIn('project_milestones.project_id', $ids)
            ->where('project_milestones.status', '<>', 'cancelled')
            ->select([
                'project_milestones.id',
                'project_milestones.project_id',
                'project_milestones.title',
                'project_milestones.status',
                'project_milestones.due_date',
                'project_milestones.completed_at',
            ])
            ->orderBy('project_milestones.due_date')
            ->get();

        $stats = $this->queries($ctx)->milestones()
            ->whereIn('project_milestones.project_id', $ids)
            ->where('project_milestones.status', '<>', 'cancelled')
            ->selectRaw(
                'project_milestones.project_id as project_id, count(*) as total, '
                . "sum(case when project_milestones.status = 'completed' then 1 else 0 end) as done, "
                . "sum(case when project_milestones.status not in ({$closed}) and project_milestones.due_date < " . Support::q($today) . ' then 1 else 0 end) as overdue'
            )
            ->groupBy('project_milestones.project_id')
            ->get()
            ->keyBy(fn($row) => (int) $row->project_id);

        return ['stats' => $stats, 'raw' => $raw];
    }

    /** @param  list<int>  $ids */
    private function ticketStats(ReportContext $ctx, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return $this->queries($ctx)->tickets()
            ->whereIn('tickets.project_id', $ids)
            ->whereNotIn('tickets.status', Support::ticketClosed())
            ->selectRaw(
                'tickets.project_id as project_id, count(*) as open_tickets, '
                . 'sum(case when tickets.severity in (' . Support::in(Support::highSeverity()) . ') then 1 else 0 end) as high'
            )
            ->groupBy('tickets.project_id')
            ->get()
            ->keyBy(fn($row) => (int) $row->project_id);
    }

    /**
     * @param  list<int>  $ids
     * @return array{stats: Collection, raw: Collection, user_ids: Collection}
     */
    private function riskData(ReportContext $ctx, array $ids, string $today): array
    {
        if ($ids === []) {
            return ['stats' => collect(), 'raw' => collect(), 'user_ids' => collect()];
        }

        $threshold = (int) config('reports.risk.high_score', 15);

        $raw = $this->queries($ctx)->risks()
            ->whereIn('project_risks.project_id', $ids)
            ->whereNotIn('project_risks.status', Support::riskClosed())
            ->select([
                'project_risks.id',
                'project_risks.project_id',
                'project_risks.title',
                'project_risks.category',
                'project_risks.probability',
                'project_risks.impact',
                'project_risks.status',
                'project_risks.owner_user_id',
                'project_risks.target_resolution_date',
            ])
            ->orderByRaw('project_risks.probability * project_risks.impact desc')
            ->get();

        $stats = $this->queries($ctx)->risks()
            ->whereIn('project_risks.project_id', $ids)
            ->whereNotIn('project_risks.status', Support::riskClosed())
            ->selectRaw("project_risks.project_id as project_id, sum(case when project_risks.probability * project_risks.impact >= {$threshold} then 1 else 0 end) as high")
            ->groupBy('project_risks.project_id')
            ->get()
            ->keyBy(fn($row) => (int) $row->project_id);

        $userIds = $raw->pluck('owner_user_id')->filter()->values();

        return ['stats' => $stats, 'raw' => $raw, 'user_ids' => $userIds];
    }

    /**
     * @param  list<int>  $ids
     * @return array{stats: Collection, raw: Collection, user_ids: Collection}
     */
    private function scopeData(ReportContext $ctx, array $ids): array
    {
        if ($ids === []) {
            return ['stats' => collect(), 'raw' => collect(), 'user_ids' => collect()];
        }

        $raw = $this->queries($ctx)->scopeChanges()
            ->whereIn('project_scope_changes.project_id', $ids)
            ->select([
                'project_scope_changes.id',
                'project_scope_changes.project_id',
                'project_scope_changes.title',
                'project_scope_changes.status',
                'project_scope_changes.requested_by',
                'project_scope_changes.decided_at',
                'project_scope_changes.requested_planned_end_date',
                'project_scope_changes.schedule_impact',
                'project_scope_changes.budget_impact',
            ])
            ->orderBy('project_scope_changes.created_at', 'desc')
            ->get();

        $stats = $this->queries($ctx)->scopeChanges()
            ->whereIn('project_scope_changes.project_id', $ids)
            ->where('project_scope_changes.status', 'pending')
            ->selectRaw('project_scope_changes.project_id as project_id, count(*) as pending')
            ->groupBy('project_scope_changes.project_id')
            ->get()
            ->keyBy(fn($row) => (int) $row->project_id);

        $userIds = $raw->pluck('requested_by')->filter()->values();

        return ['stats' => $stats, 'raw' => $raw, 'user_ids' => $userIds];
    }

    /**
     * @param  list<int>  $ids
     * @return array{rows: Collection, user_ids: Collection}
     */
    private function taskDelayData(ReportContext $ctx, array $ids, string $today): array
    {
        $closed = Support::in(Support::taskClosed());

        $tasks = $this->queries($ctx)->tasks()
            ->whereIn('tasks.project_id', $ids)
            ->where(function ($w) use ($closed, $today): void {
                $w->where('tasks.status', 'blocked')
                    ->orWhereRaw("tasks.status not in ({$closed}) and tasks.due_date < " . Support::q($today))
                    ->orWhereNotNull('tasks.delay_reason');
            })
            ->select([
                'tasks.id',
                'tasks.project_id',
                'tasks.task_number',
                'tasks.title',
                'tasks.assignee_user_id',
                'tasks.priority',
                'tasks.status',
                'tasks.due_date',
                'tasks.delay_reason',
            ])
            ->orderByRaw("case when tasks.status = 'blocked' then 0 else 1 end, tasks.due_date asc")
            ->limit(100)
            ->get();

        $userIds = $tasks->pluck('assignee_user_id')->filter()->values();

        return ['rows' => $tasks, 'user_ids' => $userIds];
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
