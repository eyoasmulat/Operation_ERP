<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;

final class WeeklyDepartmentReport extends Report
{
    private const FIELDS = [
        'tasks_due', 'tasks_done', 'tasks_overdue', 'tasks_blocked',
        'tickets_opened', 'tickets_resolved', 'tickets_open',
        'commitments', 'delivered', 'missed', 'meetings_held',
    ];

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
        return 'Per department for the week: tasks, tickets, weekly commitments and meetings side by side.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function filters(): array
    {
        return ['period', 'unit'];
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

        /** @var array<int, array<string, int>> $units  unit id (0 = no department) => counters */
        $units = [];

        $add = function (mixed $unit, array $values) use (&$units): void {
            $key = $unit === null ? 0 : (int) $unit;
            $units[$key] ??= array_fill_keys(self::FIELDS, 0);

            foreach ($values as $field => $value) {
                $units[$key][$field] += (int) $value;
            }
        };

        if ($user->can('tasks.view')) {
            $closed = Support::in(Support::taskClosed());

            $q->tasks()
                ->selectRaw(
                    'tasks.organizational_unit_id as unit_id, '
                    .'sum(case when tasks.due_date between '.Support::q($from).' and '.Support::q($to).' then 1 else 0 end) as due, '
                    .'sum(case when tasks.completed_at >= '.Support::q($fromTs).' and tasks.completed_at <= '.Support::q($toTs).' then 1 else 0 end) as done, '
                    ."sum(case when tasks.status not in ({$closed}) and tasks.due_date < ".Support::q($today).' then 1 else 0 end) as overdue, '
                    ."sum(case when tasks.status = 'blocked' then 1 else 0 end) as blocked"
                )
                ->groupBy('tasks.organizational_unit_id')
                ->get()
                ->each(fn ($row) => $add($row->unit_id, [
                    'tasks_due' => $row->due, 'tasks_done' => $row->done,
                    'tasks_overdue' => $row->overdue, 'tasks_blocked' => $row->blocked,
                ]));
        }

        if ($user->can('tickets.view')) {
            $closed = Support::in(Support::ticketClosed());

            $q->tickets()
                ->selectRaw(
                    'tickets.organizational_unit_id as unit_id, '
                    .'sum(case when tickets.reported_on between '.Support::q($from).' and '.Support::q($to).' then 1 else 0 end) as opened, '
                    .'sum(case when tickets.resolved_at >= '.Support::q($fromTs).' and tickets.resolved_at <= '.Support::q($toTs).' then 1 else 0 end) as resolved, '
                    ."sum(case when tickets.status not in ({$closed}) then 1 else 0 end) as open_now"
                )
                ->groupBy('tickets.organizational_unit_id')
                ->get()
                ->each(fn ($row) => $add($row->unit_id, [
                    'tickets_opened' => $row->opened, 'tickets_resolved' => $row->resolved, 'tickets_open' => $row->open_now,
                ]));
        }

        if ($user->can('weekly_plans.view')) {
            $delivered = Support::in(Support::commitmentDelivered());
            $missed = Support::in(Support::commitmentMissed());

            $q->commitments()
                ->where('weekly_plans.period_start', '<=', $to)
                ->where('weekly_plans.period_end', '>=', $from)
                ->selectRaw(
                    'weekly_plans.organizational_unit_id as unit_id, count(*) as planned, '
                    ."sum(case when weekly_commitments.status in ({$delivered}) then 1 else 0 end) as delivered, "
                    ."sum(case when weekly_commitments.status in ({$missed}) then 1 else 0 end) as missed"
                )
                ->groupBy('weekly_plans.organizational_unit_id')
                ->get()
                ->each(fn ($row) => $add($row->unit_id, [
                    'commitments' => $row->planned, 'delivered' => $row->delivered, 'missed' => $row->missed,
                ]));
        }

        if ($user->can('meetings.view')) {
            $ctx->applyPeriod($q->meetings(), 'meetings.starts_at', true)
                ->selectRaw("meetings.organizational_unit_id as unit_id, sum(case when meetings.status = 'completed' then 1 else 0 end) as held")
                ->groupBy('meetings.organizational_unit_id')
                ->get()
                ->each(fn ($row) => $add($row->unit_id, ['meetings_held' => $row->held]));
        }

        $names = Support::unitNames(array_keys($units));
        $totals = array_fill_keys(self::FIELDS, 0);
        $rows = [];

        foreach ($units as $unitId => $v) {
            if (array_sum($v) === 0) {
                continue;
            }

            foreach ($v as $field => $value) {
                $totals[$field] += $value;
            }

            $rows[] = [
                'unit' => $unitId === 0 ? 'Project level (no department)' : ($names[$unitId] ?? 'Unit #'.$unitId),
                'tasks_due' => $v['tasks_due'],
                'tasks_done' => $v['tasks_done'],
                'tasks_overdue' => $v['tasks_overdue'],
                'tasks_blocked' => $v['tasks_blocked'],
                'tickets_opened' => $v['tickets_opened'],
                'tickets_resolved' => $v['tickets_resolved'],
                'tickets_open' => $v['tickets_open'],
                'commitments' => $v['commitments'],
                'rate' => Support::pct($v['delivered'], $v['commitments']),
                'meetings_held' => $v['meetings_held'],
            ];
        }

        usort($rows, fn (array $a, array $b) => strcasecmp($a['unit'], $b['unit']));

        $r = ReportResult::make()->skipSectionCharts()
            ->card('Departments with activity', count($rows))
            ->card('Commitment delivery', Support::pct($totals['delivered'], $totals['commitments']), $totals['commitments'].' commitments planned')
            ->card('Meetings held', $totals['meetings_held']);

        if ($user->can('tasks.view')) {
            $r->chart('Tasks', [
                ['key' => 'active', 'label' => 'Due', 'value' => $totals['tasks_due']],
                ['key' => 'completed', 'label' => 'Done', 'value' => $totals['tasks_done']],
                ['key' => 'overdue', 'label' => 'Overdue', 'value' => $totals['tasks_overdue']],
                ['key' => 'blocked', 'label' => 'Blocked', 'value' => $totals['tasks_blocked']],
            ]);
        }

        if ($user->can('tickets.view')) {
            $r->chart('Tickets', [
                ['key' => 'active', 'label' => 'Opened', 'value' => $totals['tickets_opened']],
                ['key' => 'resolved', 'label' => 'Resolved', 'value' => $totals['tickets_resolved']],
                ['key' => 'open', 'label' => 'Still open', 'value' => $totals['tickets_open']],
            ]);
        }

        $r->section('By department', [
            'unit' => 'Department',
            'tasks_due' => 'Tasks due',
            'tasks_done' => 'Tasks done',
            'tasks_overdue' => 'Overdue',
            'tasks_blocked' => 'Blocked',
            'tickets_opened' => 'Tickets opened',
            'tickets_resolved' => 'Tickets resolved',
            'tickets_open' => 'Tickets open',
            'commitments' => 'Commitments',
            'rate' => 'Delivered',
            'meetings_held' => 'Meetings held',
        ], $rows, 'Each row is the unit the work belongs to; child units are listed separately. Overdue, blocked and open tickets are as of today.');

        return $r;
    }
}
