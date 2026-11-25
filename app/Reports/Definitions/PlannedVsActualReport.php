<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PlannedVsActualReport extends Report
{
    public function key(): string
    {
        return 'planned-vs-actual';
    }

    public function title(): string
    {
        return 'Planned versus actual deliverables';
    }

    public function description(): string
    {
        return 'What was committed in the weekly plans and project deliverables against what was actually delivered, and how late.';
    }

    public function group(): string
    {
        return 'Delivery';
    }

    public function defaultPreset(): string
    {
        return 'last_30_days';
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
            'commitment_status',
            'carry_over_status',
            'delivery_health',
        ];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $user = $ctx->user;
        $today = $ctx->todayDate();
        $r = ReportResult::make()->skipSectionCharts();
        $groups = [];

        if ($user->can('weekly_plans.view')) {
            $group = $this->commitments($r, $ctx, $q->commitments(), $today);

            if ($group !== null) {
                $groups[] = $group;
            }
        }

        if ($user->can('projects.view')) {
            $group = $this->deliverables($r, $ctx, $today);

            if ($group !== null) {
                $groups[] = $group;
            }
        }

        // Preserve existing Planned versus Delivered chart
        if ($groups !== []) {
            $r->groupedChart('Planned versus delivered', $groups);
        }

        if (!$r->hasContent()) {
            $r->note('Your role does not include access to weekly plans or projects.');
        }

        return $r;
    }

    /**
     * @return array{key: string, label: string, planned: int, delivered: int}|null
     */
    private function commitments(ReportResult $r, ReportContext $ctx, $query, string $today): ?array
    {
        $delivered = Support::commitmentDelivered();
        $missed = Support::commitmentMissed();
        $closed = Support::commitmentClosed();
        $carriedStatuses = Support::commitmentCarried();
        $cap = (int) config('reports.aggregate_limit', 50000);

        if ($ctx->hasPeriod()) {
            $query->where('weekly_plans.period_start', '<=', $ctx->toDate())
                ->where('weekly_plans.period_end', '>=', $ctx->fromDate());
        }

        if ($ctx->projectStatus !== null) {
            $query->where('projects.status', $ctx->projectStatus);
        }

        $items = $query
            ->leftJoin('tasks', 'tasks.id', '=', 'weekly_commitments.task_id')
            ->leftJoin('projects', 'projects.id', '=', 'weekly_plans.project_id')
            ->select([
                'weekly_commitments.id',
                'weekly_commitments.weekly_plan_id',
                'weekly_commitments.title',
                'weekly_commitments.status',
                'weekly_commitments.due_date',
                'weekly_commitments.actual_completed_date',
                'weekly_commitments.expected_output',
                'weekly_commitments.actual_output',
                'weekly_commitments.variance_reason',
                'weekly_commitments.assignee_user_id',
                'weekly_commitments.carried_from_commitment_id',
                'weekly_commitments.carried_to_commitment_id',
                'weekly_commitments.task_id',
                'weekly_commitments.created_at',
                'weekly_commitments.updated_at',
                'weekly_plans.id as plan_id',
                'weekly_plans.plan_number',
                'weekly_plans.period_start',
                'weekly_plans.period_end',
                'tasks.task_number',
                'tasks.delay_reason as task_delay_reason',
                'projects.id as project_id',
                'projects.project_number',
                'projects.name as project_name',
            ])
            ->limit($cap + 1)
            ->get();

        $capped = $items->count() > $cap;
        $items = $items->take($cap);

        // Preload parents to trace carry-over chains accurately
        $carriedFromIds = $items->pluck('carried_from_commitment_id')->filter()->unique()->all();
        $parentCommitments = [];
        if ($carriedFromIds !== []) {
            $parentCommitments = DB::table('weekly_commitments')
                ->join('weekly_plans', 'weekly_plans.id', '=', 'weekly_commitments.weekly_plan_id')
                ->whereIn('weekly_commitments.id', $carriedFromIds)
                ->select([
                    'weekly_commitments.id',
                    'weekly_commitments.due_date',
                    'weekly_commitments.carried_from_commitment_id',
                    'weekly_plans.plan_number',
                    'weekly_plans.period_start',
                ])
                ->get()
                ->keyBy('id')
                ->all();

            // Check second-level parents for chronic carry-overs
            $secondLevelIds = collect($parentCommitments)->pluck('carried_from_commitment_id')->filter()->unique()->all();
            if ($secondLevelIds !== []) {
                $grandParents = DB::table('weekly_commitments')
                    ->join('weekly_plans', 'weekly_plans.id', '=', 'weekly_commitments.weekly_plan_id')
                    ->whereIn('weekly_commitments.id', $secondLevelIds)
                    ->select([
                        'weekly_commitments.id',
                        'weekly_commitments.due_date',
                        'weekly_commitments.carried_from_commitment_id',
                        'weekly_plans.plan_number',
                        'weekly_plans.period_start',
                    ])
                    ->get()
                    ->keyBy('id')
                    ->all();
                foreach ($grandParents as $gid => $gp) {
                    $parentCommitments[$gid] = $gp;
                }
            }
        }

        // Preload task rejections / returns
        $taskIds = $items->pluck('task_id')->filter()->unique()->all();
        $taskReturnCount = 0;
        if ($taskIds !== []) {
            $taskReturnCount = DB::table('task_status_histories')
                ->whereIn('task_id', $taskIds)
                ->where(function ($w) {
                    $w->where('decision', 'returned')
                        ->orWhere('to_status', 'rejected')
                        ->orWhere('reason', 'like', '%reject%')
                        ->orWhere('reason', 'like', '%return%');
                })
                ->count();
        }

        $blank = fn(): array => [
            'planned' => 0,
            'delivered' => 0,
            'on_time' => 0,
            'late' => 0,
            'missed' => 0,
            'open' => 0,
            'carried' => 0,
            'chronic_carried' => 0,
            'delays' => [],
        ];

        $all = $blank();
        $byUser = [];
        $detail = [];
        $delayAnalysisRows = [];
        $carryOverHistoryRows = [];
        $weeklyPerformance = [];
        $carryOverWeekly = [];

        $delayReasonCounts = [];
        $delayedCommitmentsCount = 0;
        $totalDelayDays = 0;

        foreach ($items as $c) {
            $isDelivered = in_array($c->status, $delivered, true);
            $isMissed = in_array($c->status, $missed, true);
            $isOpen = !in_array($c->status, $closed, true);
            $target = $c->due_date ?? $c->period_end;
            $variance = $isDelivered && $c->actual_completed_date !== null ? Support::days($target, $c->actual_completed_date) : null;
            $late = $variance !== null && $variance > 0;
            $userKey = (int) ($c->assignee_user_id ?? 0);

            // Carry-Over detection & depth tracking
            $carryOverCount = 0;
            $originalWeek = $c->plan_number ? 'Plan ' . $c->plan_number : '—';
            $originalDate = $target;

            if ($c->carried_from_commitment_id !== null) {
                $carryOverCount = 1;
                $pid = (int) $c->carried_from_commitment_id;
                if (isset($parentCommitments[$pid])) {
                    $parent = $parentCommitments[$pid];
                    $originalWeek = 'Plan ' . $parent->plan_number;
                    $originalDate = $parent->due_date ?? $originalDate;

                    if ($parent->carried_from_commitment_id !== null) {
                        $carryOverCount = 2;
                        $gpid = (int) $parent->carried_from_commitment_id;
                        if (isset($parentCommitments[$gpid])) {
                            $grandParent = $parentCommitments[$gpid];
                            $originalWeek = 'Plan ' . $grandParent->plan_number;
                            $originalDate = $grandParent->due_date ?? $originalDate;
                            if ($grandParent->carried_from_commitment_id !== null) {
                                $carryOverCount = 3;
                            }
                        }
                    }
                }
            } elseif ($c->carried_to_commitment_id !== null || in_array($c->status, $carriedStatuses, true)) {
                $carryOverCount = 1;
            }

            $isCarried = $carryOverCount > 0 || in_array($c->status, $carriedStatuses, true);
            $isChronic = $carryOverCount >= 2;

            $apply = function (array &$b) use ($isDelivered, $isMissed, $isOpen, $late, $variance, $isCarried, $isChronic): void {
                $b['planned']++;
                $b['delivered'] += $isDelivered ? 1 : 0;
                $b['missed'] += $isMissed ? 1 : 0;
                $b['open'] += $isOpen ? 1 : 0;
                $b['carried'] += $isCarried ? 1 : 0;
                $b['chronic_carried'] += $isChronic ? 1 : 0;

                if ($isDelivered) {
                    if ($late) {
                        $b['late']++;
                        $b['delays'][] = (int) $variance;
                    } else {
                        $b['on_time']++;
                    }
                }
            };

            $byUser[$userKey] ??= $blank();
            $apply($all);
            $apply($byUser[$userKey]);

            $overdueOpen = $isOpen && $target !== null && $target < $today;
            $rank = $isMissed ? 0 : ($late ? 1 : ($overdueOpen ? 2 : ($isOpen ? 3 : 4)));

            // Existing Section 2 detail row
            $detail[] = [
                '_rank' => $rank,
                '_variance' => $variance ?? 0,
                'plan' => Support::link((string) $c->plan_number, '/weekly-plans/' . $c->plan_id),
                'title' => $c->title,
                'assignee_id' => $userKey,
                'planned' => Str::limit((string) ($c->expected_output ?? ''), 80) ?: '—',
                'actual' => Str::limit((string) ($c->actual_output ?? ''), 80) ?: '—',
                'target' => Support::date($target),
                'completed' => Support::date($c->actual_completed_date),
                'variance' => $variance === null ? '—' : ($variance > 0 ? '+' . $variance : (string) $variance),
                'status' => Support::humanize($c->status),
                'reason' => Str::limit((string) ($c->variance_reason ?? ''), 80) ?: '—',
                'carry_overs' => $carryOverCount > 0 ? $carryOverCount . 'x' : 'None',
                'action' => Support::link('View Details', '/weekly-plans/' . $c->plan_id),
            ];

            // Section 4: Delay Analysis row (for late delivered or open overdue commitments)
            $isDelayedItem = $late || $overdueOpen;
            if ($isDelayedItem) {
                $delayDays = $late ? (int) $variance : ($target ? Carbon::parse($today)->diffInDays(Carbon::parse($target)) : 0);
                $delayedCommitmentsCount++;
                $totalDelayDays += $delayDays;

                $reason = trim((string) ($c->variance_reason ?: $c->task_delay_reason));
                $reasonLabel = $reason !== '' ? $reason : 'Unspecified Delay';
                $delayReasonCounts[$reasonLabel] = ($delayReasonCounts[$reasonLabel] ?? 0) + 1;

                $projLabel = $c->project_number ? $c->project_number . ' · ' . $c->project_name : '—';
                $delayAnalysisRows[] = [
                    'commitment_task' => $c->title . ($c->task_number ? ' (' . $c->task_number . ')' : ''),
                    'project' => $projLabel,
                    'assignee_id' => $userKey,
                    'planned_date' => Support::date($target),
                    'actual_date' => $c->actual_completed_date ? Support::date($c->actual_completed_date) : 'Pending',
                    'delay_days' => $delayDays . 'd',
                    'variance_reason' => $reasonLabel,
                    'status' => Support::humanize($c->status),
                ];
            }

            // Section 5: Carry-Over History Tracking row
            if ($isCarried) {
                $carryOverHistoryRows[] = [
                    'title' => $c->title,
                    'assignee_id' => $userKey,
                    'original_week' => $originalWeek,
                    'original_date' => Support::date($originalDate),
                    'current_week' => 'Plan ' . $c->plan_number,
                    'carry_over_count' => $carryOverCount . ' week(s)',
                    'completion_date' => $c->actual_completed_date ? Support::date($c->actual_completed_date) : 'Pending',
                    'delay_days' => $variance !== null ? ($variance > 0 ? '+' . $variance . 'd' : $variance . 'd') : '—',
                    'variance_reason' => $c->variance_reason ?: '—',
                    'status' => Support::humanize($c->status),
                    'action' => Support::link('View Details', '/weekly-plans/' . $c->plan_id),
                ];
            }

            // Weekly trend aggregations
            $weekLabel = 'Plan ' . $c->plan_number . ($c->period_start ? ' (' . Carbon::parse($c->period_start)->format('M d') . ')' : '');
            $weeklyPerformance[$weekLabel] ??= ['planned' => 0, 'delivered' => 0, 'on_time' => 0, 'carried' => 0, 'missed' => 0];
            $weeklyPerformance[$weekLabel]['planned']++;
            $weeklyPerformance[$weekLabel]['delivered'] += $isDelivered ? 1 : 0;
            $weeklyPerformance[$weekLabel]['on_time'] += ($isDelivered && !$late) ? 1 : 0;
            $weeklyPerformance[$weekLabel]['carried'] += $isCarried ? 1 : 0;
            $weeklyPerformance[$weekLabel]['missed'] += $isMissed ? 1 : 0;

            $carryOverWeekly[$weekLabel] ??= ['carried' => 0, 'chronic' => 0, 'completed_after_carry' => 0, 'open_carried' => 0];
            $carryOverWeekly[$weekLabel]['carried'] += $isCarried ? 1 : 0;
            $carryOverWeekly[$weekLabel]['chronic'] += $isChronic ? 1 : 0;
            $carryOverWeekly[$weekLabel]['completed_after_carry'] += ($isCarried && $isDelivered) ? 1 : 0;
            $carryOverWeekly[$weekLabel]['open_carried'] += ($isCarried && $isOpen) ? 1 : 0;
        }

        // Previous Period calculations for KPI cards
        $prevData = null;
        if ($ctx->hasPeriod()) {
            $prevPeriod = $ctx->previousPeriod();
            if ($prevPeriod !== null) {
                $prevFrom = $prevPeriod[0]->toDateString();
                $prevTo = $prevPeriod[1]->toDateString();

                $prevItems = $this->queries($ctx)->commitments()
                    ->where('weekly_plans.period_start', '<=', $prevTo)
                    ->where('weekly_plans.period_end', '>=', $prevFrom)
                    ->select(['weekly_commitments.id', 'weekly_commitments.status', 'weekly_commitments.carried_from_commitment_id', 'weekly_commitments.carried_to_commitment_id'])
                    ->get();

                $prevPlanned = $prevItems->count();
                $prevDelivered = $prevItems->whereIn('status', $delivered)->count();
                $prevMissed = $prevItems->whereIn('status', $missed)->count();
                $prevCarried = $prevItems->filter(fn($i) => in_array($i->status, $carriedStatuses, true) || $i->carried_to_commitment_id !== null || $i->carried_from_commitment_id !== null)->count();
                $prevChronic = $prevItems->whereNotNull('carried_from_commitment_id')->count();

                $prevData = [
                    'planned' => $prevPlanned,
                    'delivered' => $prevDelivered,
                    'missed' => $prevMissed,
                    'carried' => $prevCarried,
                    'chronic' => $prevChronic,
                    'carry_rate' => $prevPlanned > 0 ? (int) round(($prevCarried / $prevPlanned) * 100) : 0,
                ];
            }
        }

        $carryOverRate = $all['planned'] > 0 ? (int) round(($all['carried'] / $all['planned']) * 100) : 0;

        /*
         * BUILD KPI CARDS (Preserve existing 6 commitment cards + 4 new Carry-Over cards)
         */
        $cmp = fn($key, $curr, $rev = false) => $prevData !== null ? $this->comparison($curr, $prevData[$key] ?? null, $rev) : null;

        // Group 1: Existing 6 Commitment KPIs
        $r->card('Commitments planned', $all['planned'], null, 'neutral', $cmp('planned', $all['planned']), 'Commitment Execution');
        $r->card('Delivered', Support::pct($all['delivered'], $all['planned']), $all['delivered'] . ' of ' . $all['planned'], 'good', null, 'Commitment Execution');
        $r->card('Delivered on time', Support::pct($all['on_time'], $all['delivered']), $all['late'] . ' delivered late', 'neutral', null, 'Commitment Execution');
        $r->card('Average delay when late', Support::avg($all['delays']) . ' days', null, 'neutral', null, 'Commitment Execution');
        $r->card('Missed', $all['missed'], null, $all['missed'] > 0 ? 'bad' : 'good', $cmp('missed', $all['missed'], true), 'Commitment Execution');
        $r->card('Still open', $all['open'], null, $all['open'] > 0 ? 'warn' : 'good', null, 'Commitment Execution');

        // Group 2: Carry-Over Analysis KPIs (Section 2 of requirements)
        $r->card(
            'Carry-Over Rate',
            $all['planned'] > 0 ? $carryOverRate . '%' : '—',
            $all['carried'] . ' of ' . $all['planned'] . ' commitments moved across weeks',
            $carryOverRate > 20 ? 'bad' : ($carryOverRate > 10 ? 'warn' : 'good'),
            $prevData !== null ? $this->comparison($carryOverRate, $prevData['carry_rate'], true, true) : null,
            'Carry-Over & Accountability'
        );
        $r->card('Carried-Over Commitments', $all['carried'], 'Commitments moved from original planned week', $all['carried'] > 0 ? 'warn' : 'good', $cmp('carried', $all['carried'], true), 'Carry-Over & Accountability');
        $r->card('Chronic Carry-Over Items (2+ weeks)', $all['chronic_carried'], 'Commitments repeatedly moved across 2 or more weeks', $all['chronic_carried'] > 0 ? 'bad' : 'good', $cmp('chronic', $all['chronic_carried'], true), 'Carry-Over & Accountability');
        $r->card('Missed Commitments Count', $all['missed'], 'Commitments not delivered and marked missed', $all['missed'] > 0 ? 'bad' : 'good', $cmp('missed', $all['missed'], true), 'Carry-Over & Accountability');

        /*
         * BUILD NEW CHARTS:
         * 1. Weekly Delivery Performance Trend (Section 3)
         * 2. Carry-Over Trend Analysis (Section 4)
         */
        if ($weeklyPerformance !== []) {
            $weeklyRows = [];
            foreach (array_slice($weeklyPerformance, -8, 8, true) as $wLabel => $metrics) {
                $weeklyRows[] = [
                    'key' => $wLabel,
                    'label' => $wLabel,
                    'values' => [
                        'planned' => $metrics['planned'],
                        'delivered' => $metrics['delivered'],
                        'on_time' => $metrics['on_time'],
                        'carried' => $metrics['carried'],
                        'missed' => $metrics['missed'],
                    ],
                ];
            }
            $r->seriesChart('Weekly Delivery Performance Trend', $weeklyRows, [
                ['key' => 'planned', 'label' => 'Planned', 'color' => '#64748B'],
                ['key' => 'delivered', 'label' => 'Delivered', 'color' => '#10B981'],
                ['key' => 'on_time', 'label' => 'Delivered On Time', 'color' => '#059669'],
                ['key' => 'carried', 'label' => 'Carried Over', 'color' => '#F59E0B'],
                ['key' => 'missed', 'label' => 'Missed', 'color' => '#EF4444'],
            ]);
        }

        if ($carryOverWeekly !== []) {
            $carryRows = [];
            foreach (array_slice($carryOverWeekly, -8, 8, true) as $wLabel => $metrics) {
                $carryRows[] = [
                    'key' => $wLabel,
                    'label' => $wLabel,
                    'values' => [
                        'carried' => $metrics['carried'],
                        'chronic' => $metrics['chronic'],
                        'completed_after_carry' => $metrics['completed_after_carry'],
                        'open_carried' => $metrics['open_carried'],
                    ],
                ];
            }
            $r->seriesChart('Carry-Over Trend Analysis', $carryRows, [
                ['key' => 'carried', 'label' => 'Carry-Over Count', 'color' => '#F59E0B'],
                ['key' => 'chronic', 'label' => 'Chronic Carry-Over (2+ wks)', 'color' => '#EF4444'],
                ['key' => 'completed_after_carry', 'label' => 'Completed After Carry', 'color' => '#10B981'],
                ['key' => 'open_carried', 'label' => 'Still Open Carry-Over', 'color' => '#6366F1'],
            ]);
        }

        /*
         * BUILD SECTION 1: WEEKLY COMMITMENTS BY PERSON (Preserved + 6 New Columns)
         */
        $names = Support::userNames(array_keys($byUser));
        $userRows = [];

        foreach ($byUser as $id => $b) {
            $compPct = $b['planned'] > 0 ? (int) round(($b['delivered'] / $b['planned']) * 100) : 0;
            $onTimePct = $b['delivered'] > 0 ? (int) round(($b['on_time'] / $b['delivered']) * 100) : 0;
            $missedPct = $b['planned'] > 0 ? (int) round(($b['missed'] / $b['planned']) * 100) : 0;

            $userRows[] = [
                'name' => $id === 0 ? 'Unassigned' : ($names[$id] ?? 'User #' . $id),
                'planned' => $b['planned'],
                'delivered' => $b['delivered'],
                'on_time' => $b['on_time'],
                'late' => $b['late'],
                'missed' => $b['missed'],
                'open' => $b['open'],
                'rate' => Support::pct($b['delivered'], $b['planned']),
                'delay' => Support::avg($b['delays']),
                // 6 New Columns
                'carried' => $b['carried'],
                'chronic_carried' => $b['chronic_carried'],
                'completion_rate' => $compPct . '%',
                'on_time_rate' => $onTimePct . '%',
                'avg_delay' => Support::avg($b['delays']) . 'd',
                'missed_rate' => $missedPct . '%',
            ];
        }

        usort($userRows, fn(array $a, array $b) => strcasecmp($a['name'], $b['name']));

        $r->section('Weekly commitments by person', [
            'name' => 'Person',
            'planned' => 'Planned',
            'delivered' => 'Delivered',
            'on_time' => 'On time',
            'late' => 'Late',
            'missed' => 'Missed',
            'open' => 'Still open',
            'rate' => 'Delivery rate',
            'delay' => 'Avg delay (days)',
            'carried' => 'Carry-Over',
            'chronic_carried' => 'Chronic Carry (2+ wks)',
            'completion_rate' => 'Completion Rate',
            'on_time_rate' => 'On-Time Rate',
            'avg_delay' => 'Avg Delay Days',
            'missed_rate' => 'Missed Rate',
        ], $userRows, 'Plans whose week overlaps the period. Enhanced with carry-over accountability and on-time delivery rates.');

        /*
         * BUILD SECTION 2: WEEKLY COMMITMENTS: PLANNED VERSUS ACTUAL (Preserved + New Columns)
         */
        usort($detail, fn(array $a, array $b) => [$a['_rank'], -$a['_variance']] <=> [$b['_rank'], -$b['_variance']]);
        $truncated = count($detail) > $ctx->limit;
        $detail = array_slice($detail, 0, $ctx->limit);

        foreach ($detail as &$row) {
            $row['assignee'] = $row['assignee_id'] === 0 ? 'Unassigned' : ($names[$row['assignee_id']] ?? '—');
            unset($row['_rank'], $row['_variance'], $row['assignee_id']);
        }
        unset($row);

        $r->section('Weekly commitments: planned versus actual', [
            'plan' => 'Plan',
            'title' => 'Commitment',
            'assignee' => 'Assignee',
            'planned' => 'Planned output',
            'actual' => 'Actual output',
            'target' => 'Planned date',
            'completed' => 'Actual date',
            'variance' => 'Variance (days)',
            'status' => 'Status',
            'reason' => 'Variance reason',
            'carry_overs' => 'Carry-Overs',
            'action' => 'Action',
        ], $detail, 'Missed first, then late, then overdue and open. Variance is positive when delivered after the planned date.', $truncated);

        /*
         * BUILD SECTION 4: DELIVERY DELAY ROOT-CAUSE ANALYSIS (Section 5 of requirements)
         */
        foreach ($delayAnalysisRows as &$dRow) {
            $dRow['assignee'] = $dRow['assignee_id'] === 0 ? 'Unassigned' : ($names[$dRow['assignee_id']] ?? '—');
            unset($dRow['assignee_id']);
        }
        unset($dRow);

        arsort($delayReasonCounts);
        $mostCommonReason = array_key_first($delayReasonCounts) ?? 'None';
        $avgDelayOverall = $delayedCommitmentsCount > 0 ? round($totalDelayDays / $delayedCommitmentsCount, 1) : 0;

        $r->section('Delivery delay root-cause analysis', [
            'commitment_task' => 'Commitment / Task',
            'project' => 'Project',
            'assignee' => 'Assignee',
            'planned_date' => 'Planned Date',
            'actual_date' => 'Actual Date',
            'delay_days' => 'Delay Days',
            'variance_reason' => 'Variance / Delay Reason',
            'status' => 'Status',
        ], array_slice($delayAnalysisRows, 0, $ctx->limit), "Delayed commitments: {$delayedCommitmentsCount} items, Average delay: {$avgDelayOverall} days, Most common cause: {$mostCommonReason}, Task rejections / rework returns: {$taskReturnCount}.", count($delayAnalysisRows) > $ctx->limit);

        /*
         * BUILD SECTION 5: COMMITMENT CARRY-OVER & HISTORY TRACKING (Section 8 of requirements)
         */
        foreach ($carryOverHistoryRows as &$cRow) {
            $cRow['assignee'] = $cRow['assignee_id'] === 0 ? 'Unassigned' : ($names[$cRow['assignee_id']] ?? '—');
            unset($cRow['assignee_id']);
        }
        unset($cRow);

        $r->section('Commitment carry-over history & tracking', [
            'title' => 'Commitment Title',
            'assignee' => 'Assignee',
            'original_week' => 'Original Planned Week',
            'original_date' => 'Original Planned Date',
            'current_week' => 'Current Planned Week',
            'carry_over_count' => 'Carry-Overs',
            'completion_date' => 'Actual Completion',
            'delay_days' => 'Delay Days',
            'variance_reason' => 'Variance Reason',
            'status' => 'Status',
            'action' => 'Action',
        ], array_slice($carryOverHistoryRows, 0, $ctx->limit), 'Chronological tracking of commitments moved across planning cycles and their execution state.', count($carryOverHistoryRows) > $ctx->limit);

        if ($capped) {
            $r->note('More than ' . number_format($cap) . ' commitments matched; the figures cover the first ' . number_format($cap) . '.');
        }

        return [
            'key' => 'commitments',
            'label' => 'Weekly commitments',
            'planned' => $all['planned'],
            'delivered' => $all['delivered'],
        ];
    }

    /**
     * @return array{key: string, label: string, planned: int, delivered: int}|null
     */
    private function deliverables(ReportResult $r, ReportContext $ctx, string $today): ?array
    {
        $done = Support::deliverableDone();

        $delivQuery = $this->queries($ctx)->deliverables()
            ->join('projects', 'projects.id', '=', 'project_deliverables.project_id');

        if ($ctx->hasPeriod()) {
            $delivQuery->where(function ($w) use ($ctx): void {
                $w->whereBetween('project_deliverables.due_date', [$ctx->fromDate(), $ctx->toDate()])
                    ->orWhere(function ($acc) use ($ctx): void {
                        $acc->whereNotNull('project_deliverables.accepted_at')
                            ->where('project_deliverables.accepted_at', '>=', $ctx->fromTs())
                            ->where('project_deliverables.accepted_at', '<=', $ctx->toTs());
                    });
            });
        }

        if ($ctx->projectStatus !== null) {
            $delivQuery->where('projects.status', $ctx->projectStatus);
        }

        $rows = $delivQuery
            ->select(
                'project_deliverables.id',
                'project_deliverables.title',
                'project_deliverables.status',
                'project_deliverables.due_date',
                'project_deliverables.accepted_at',
                'projects.id as project_id',
                'projects.project_number',
                'projects.name as project_name'
            )
            ->orderBy('project_deliverables.due_date')
            ->limit($ctx->limit + 1)
            ->get();

        $truncated = $rows->count() > $ctx->limit;
        $rows = $rows->take($ctx->limit);

        // Preload project metrics to enhance each row with Project Delivery Health
        $projectIds = $rows->pluck('project_id')->unique()->all();
        $projectMetrics = [];

        if ($projectIds !== []) {
            $allProjDeliverables = DB::table('project_deliverables')
                ->whereIn('project_id', $projectIds)
                ->select(['id', 'project_id', 'status', 'due_date', 'accepted_at'])
                ->get();

            foreach ($allProjDeliverables as $pd) {
                $pid = (int) $pd->project_id;
                $projectMetrics[$pid] ??= [
                    'total' => 0,
                    'completed' => 0,
                    'pending' => 0,
                    'overdue' => 0,
                    'delays' => [],
                ];
                $projectMetrics[$pid]['total']++;
                $isPdDone = in_array($pd->status, $done, true);
                $isPdOverdue = !$isPdDone && $pd->due_date !== null && $pd->due_date < $today;

                if ($isPdDone) {
                    $projectMetrics[$pid]['completed']++;
                    if ($pd->accepted_at && $pd->due_date) {
                        $v = Support::days($pd->due_date, $pd->accepted_at);
                        if ($v > 0) {
                            $projectMetrics[$pid]['delays'][] = $v;
                        }
                    }
                } else {
                    $projectMetrics[$pid]['pending']++;
                    if ($isPdOverdue) {
                        $projectMetrics[$pid]['overdue']++;
                    }
                }
            }
        }

        $accepted = 0;
        $acceptedLate = 0;
        $overdue = 0;
        $detail = [];

        foreach ($rows as $d) {
            $isDone = in_array($d->status, $done, true);
            $variance = $d->accepted_at !== null && $d->due_date !== null ? Support::days($d->due_date, $d->accepted_at) : null;
            $isOverdue = !$isDone && $d->due_date !== null && $d->due_date < $today;

            $accepted += $isDone ? 1 : 0;
            $acceptedLate += $variance !== null && $variance > 0 ? 1 : 0;
            $overdue += $isOverdue ? 1 : 0;

            // Project Health calculation
            $pid = (int) $d->project_id;
            $pm = $projectMetrics[$pid] ?? ['total' => 1, 'completed' => $isDone ? 1 : 0, 'pending' => $isDone ? 0 : 1, 'overdue' => $isOverdue ? 1 : 0, 'delays' => []];
            $pmTotal = $pm['total'];
            $pmComp = $pm['completed'];
            $pmOverdue = $pm['overdue'];
            $pmPending = $pm['pending'];
            $acceptRate = $pmTotal > 0 ? (int) round(($pmComp / $pmTotal) * 100) : 0;
            $avgDelayDays = count($pm['delays']) > 0 ? (int) round(array_sum($pm['delays']) / count($pm['delays'])) : 0;

            $health = 'On Track';
            if ($pmTotal > 0 && $pmOverdue === 0 && $pmPending === 0) {
                $health = 'Completed';
            } elseif ($pmOverdue > 0) {
                $health = 'Delayed';
            } elseif ($acceptRate < 75 || $avgDelayDays > 0) {
                $health = 'At Risk';
            }

            // Optional filter by delivery health
            if ($ctx->deliveryHealth !== null && strtolower($health) !== strtolower(str_replace('_', ' ', $ctx->deliveryHealth))) {
                continue;
            }

            $detail[] = [
                'project' => Support::link($d->project_number . ' · ' . $d->project_name, '/projects/' . $d->project_id),
                'title' => $d->title,
                'due' => Support::date($d->due_date),
                'status' => Support::humanize($d->status),
                'accepted' => Support::date($d->accepted_at),
                'variance' => $variance === null ? '—' : ($variance > 0 ? '+' . $variance : (string) $variance),
                'flag' => $isOverdue ? 'Overdue' : '',
                // Enhanced columns
                'planned_count' => $pmTotal,
                'completed_count' => $pmComp,
                'pending_count' => $pmPending,
                'overdue_count' => $pmOverdue,
                'acceptance_rate' => $acceptRate . '%',
                'delivery_progress' => $acceptRate . '%',
                'avg_delay' => $avgDelayDays . 'd',
                'delivery_health' => $health,
            ];
        }

        // Preserve existing 3 deliverable KPI cards
        $r->card('Project deliverables due', $rows->count(), null, 'neutral', null, 'Project Deliverables Performance')
            ->card('Delivered or accepted', Support::pct($accepted, $rows->count()), $acceptedLate . ' accepted after the due date', 'good', null, 'Project Deliverables Performance')
            ->card('Overdue deliverables', $overdue, null, $overdue > 0 ? 'bad' : 'good', null, 'Project Deliverables Performance');

        // Preserve Section 3: Project Deliverables with all existing columns + new columns
        $r->section('Project deliverables: planned versus actual', [
            'project' => 'Project',
            'title' => 'Deliverable',
            'due' => 'Due',
            'status' => 'Status',
            'accepted' => 'Accepted on',
            'variance' => 'Variance (days)',
            'flag' => 'Flag',
            'planned_count' => 'Total Planned',
            'completed_count' => 'Completed',
            'pending_count' => 'Pending',
            'overdue_count' => 'Overdue',
            'acceptance_rate' => 'Acceptance Rate',
            'delivery_progress' => 'Progress',
            'avg_delay' => 'Avg Delay',
            'delivery_health' => 'Project Health',
        ], $detail, 'Deliverables whose due date falls in the period. Enhanced with comprehensive project delivery health indicators.', $truncated);

        return [
            'key' => 'deliverables',
            'label' => 'Project deliverables',
            'planned' => $rows->count(),
            'delivered' => $accepted,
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
