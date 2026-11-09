<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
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

        if ($groups !== []) {
            $r->groupedChart('Planned versus delivered', $groups);
        }

        if (! $r->hasContent()) {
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
        $cap = (int) config('reports.aggregate_limit', 50000);

        if ($ctx->hasPeriod()) {
            $query->where('weekly_plans.period_start', '<=', $ctx->toDate())->where('weekly_plans.period_end', '>=', $ctx->fromDate());
        }

        $items = $query
            ->select(
                'weekly_commitments.id', 'weekly_commitments.title', 'weekly_commitments.status', 'weekly_commitments.due_date',
                'weekly_commitments.actual_completed_date', 'weekly_commitments.expected_output', 'weekly_commitments.actual_output',
                'weekly_commitments.variance_reason', 'weekly_commitments.assignee_user_id',
                'weekly_plans.id as plan_id', 'weekly_plans.plan_number', 'weekly_plans.period_end'
            )
            ->limit($cap + 1)
            ->get();

        $capped = $items->count() > $cap;
        $items = $items->take($cap);

        $blank = fn (): array => ['planned' => 0, 'delivered' => 0, 'on_time' => 0, 'late' => 0, 'missed' => 0, 'open' => 0, 'delays' => []];
        $all = $blank();
        $byUser = [];
        $detail = [];

        foreach ($items as $c) {
            $isDelivered = in_array($c->status, $delivered, true);
            $isMissed = in_array($c->status, $missed, true);
            $isOpen = ! in_array($c->status, $closed, true);
            $target = $c->due_date ?? $c->period_end;
            $variance = $isDelivered && $c->actual_completed_date !== null ? Support::days($target, $c->actual_completed_date) : null;
            $late = $variance !== null && $variance > 0;
            $userKey = (int) ($c->assignee_user_id ?? 0);

            $apply = function (array &$b) use ($isDelivered, $isMissed, $isOpen, $late, $variance): void {
                $b['planned']++;
                $b['delivered'] += $isDelivered ? 1 : 0;
                $b['missed'] += $isMissed ? 1 : 0;
                $b['open'] += $isOpen ? 1 : 0;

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

            $detail[] = [
                '_rank' => $rank,
                '_variance' => $variance ?? 0,
                'plan' => Support::link((string) $c->plan_number, '/weekly-plans/'.$c->plan_id),
                'title' => $c->title,
                'assignee_id' => $userKey,
                'planned' => Str::limit((string) ($c->expected_output ?? ''), 80) ?: '—',
                'actual' => Str::limit((string) ($c->actual_output ?? ''), 80) ?: '—',
                'target' => Support::date($target),
                'completed' => Support::date($c->actual_completed_date),
                'variance' => $variance === null ? '—' : ($variance > 0 ? '+'.$variance : (string) $variance),
                'status' => Support::humanize($c->status),
                'reason' => Str::limit((string) ($c->variance_reason ?? ''), 80) ?: '—',
            ];
        }

        $r->card('Commitments planned', $all['planned'])
            ->card('Delivered', Support::pct($all['delivered'], $all['planned']), $all['delivered'].' of '.$all['planned'], 'good')
            ->card('Delivered on time', Support::pct($all['on_time'], $all['delivered']), $all['late'].' delivered late')
            ->card('Average delay when late', Support::avg($all['delays']).' days')
            ->card('Missed', $all['missed'], null, $all['missed'] > 0 ? 'bad' : 'good')
            ->card('Still open', $all['open'], null, $all['open'] > 0 ? 'warn' : 'good');

        $names = Support::userNames(array_keys($byUser));
        $userRows = [];

        foreach ($byUser as $id => $b) {
            $userRows[] = [
                'name' => $id === 0 ? 'Unassigned' : ($names[$id] ?? 'User #'.$id),
                'planned' => $b['planned'], 'delivered' => $b['delivered'], 'on_time' => $b['on_time'], 'late' => $b['late'],
                'missed' => $b['missed'], 'open' => $b['open'],
                'rate' => Support::pct($b['delivered'], $b['planned']),
                'delay' => Support::avg($b['delays']),
            ];
        }

        usort($userRows, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        $r->section('Weekly commitments by person', [
            'name' => 'Person', 'planned' => 'Planned', 'delivered' => 'Delivered', 'on_time' => 'On time', 'late' => 'Late',
            'missed' => 'Missed', 'open' => 'Still open', 'rate' => 'Delivery rate', 'delay' => 'Avg delay (days)',
        ], $userRows, 'Plans whose week overlaps the period. A commitment counts as delivered when its status is one of the delivered statuses in config/reports.php.');

        usort($detail, fn (array $a, array $b) => [$a['_rank'], -$a['_variance']] <=> [$b['_rank'], -$b['_variance']]);
        $truncated = count($detail) > $ctx->limit;
        $detail = array_slice($detail, 0, $ctx->limit);

        foreach ($detail as &$row) {
            $row['assignee'] = $row['assignee_id'] === 0 ? 'Unassigned' : ($names[$row['assignee_id']] ?? '—');
            unset($row['_rank'], $row['_variance'], $row['assignee_id']);
        }

        unset($row);

        $r->section('Weekly commitments: planned versus actual', [
            'plan' => 'Plan', 'title' => 'Commitment', 'assignee' => 'Assignee', 'planned' => 'Planned output', 'actual' => 'Actual output',
            'target' => 'Planned date', 'completed' => 'Actual date', 'variance' => 'Variance (days)', 'status' => 'Status', 'reason' => 'Variance reason',
        ], $detail, 'Missed first, then late, then overdue and open. Variance is positive when delivered after the planned date.', $truncated);

        if ($capped) {
            $r->note('More than '.number_format($cap).' commitments matched; the figures cover the first '.number_format($cap).'.');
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

        $rows = $ctx->applyPeriod($this->queries($ctx)->deliverables(), 'project_deliverables.due_date')
            ->join('projects', 'projects.id', '=', 'project_deliverables.project_id')
            ->select(
                'project_deliverables.title', 'project_deliverables.status', 'project_deliverables.due_date', 'project_deliverables.accepted_at',
                'projects.id as project_id', 'projects.project_number', 'projects.name as project_name'
            )
            ->orderBy('project_deliverables.due_date')
            ->limit($ctx->limit + 1)
            ->get();

        $truncated = $rows->count() > $ctx->limit;
        $rows = $rows->take($ctx->limit);

        $accepted = 0;
        $acceptedLate = 0;
        $overdue = 0;
        $detail = [];

        foreach ($rows as $d) {
            $isDone = in_array($d->status, $done, true);
            $variance = $d->accepted_at !== null && $d->due_date !== null ? Support::days($d->due_date, $d->accepted_at) : null;
            $isOverdue = ! $isDone && $d->due_date !== null && $d->due_date < $today;

            $accepted += $isDone ? 1 : 0;
            $acceptedLate += $variance !== null && $variance > 0 ? 1 : 0;
            $overdue += $isOverdue ? 1 : 0;

            $detail[] = [
                'project' => Support::link($d->project_number.' · '.$d->project_name, '/projects/'.$d->project_id),
                'title' => $d->title,
                'due' => Support::date($d->due_date),
                'status' => Support::humanize($d->status),
                'accepted' => Support::date($d->accepted_at),
                'variance' => $variance === null ? '—' : ($variance > 0 ? '+'.$variance : (string) $variance),
                'flag' => $isOverdue ? 'Overdue' : '',
            ];
        }

        $r->card('Project deliverables due', $rows->count())
            ->card('Delivered or accepted', Support::pct($accepted, $rows->count()), $acceptedLate.' accepted after the due date', 'good')
            ->card('Overdue deliverables', $overdue, null, $overdue > 0 ? 'bad' : 'good');

        $r->section('Project deliverables: planned versus actual', [
            'project' => 'Project', 'title' => 'Deliverable', 'due' => 'Due', 'status' => 'Status', 'accepted' => 'Accepted on',
            'variance' => 'Variance (days)', 'flag' => 'Flag',
        ], $detail, 'Deliverables whose due date falls in the period.', $truncated);

        return [
            'key' => 'deliverables',
            'label' => 'Project deliverables',
            'planned' => $rows->count(),
            'delivered' => $accepted,
        ];
    }
}
