<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Illuminate\Support\Facades\DB;

final class EmployeeWorkloadReport extends Report
{
    public function key(): string
    {
        return 'employee-workload';
    }

    public function title(): string
    {
        return 'Employee workload report';
    }

    public function description(): string
    {
        return 'Open work per person: tasks, overdue items, estimated hours against capacity, commitments, tickets and meetings.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function filters(): array
    {
        return ['period', 'unit', 'project'];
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
        $from = $ctx->fromDate() ?? '1900-01-01';
        $to = $ctx->toDate() ?? '2999-12-31';

        /** @var array<int, array<string, int|float>> $people */
        $people = [];
        $blank = fn (): array => [
            'open' => 0, 'overdue' => 0, 'due' => 0, 'hours' => 0.0, 'unestimated' => 0,
            'commitments' => 0, 'commit_hours' => 0.0, 'tickets' => 0, 'meetings' => 0,
        ];
        $add = function (mixed $uid, array $values) use (&$people, $blank): void {
            if ($uid === null) {
                return;
            }

            $people[(int) $uid] ??= $blank();

            foreach ($values as $field => $value) {
                $people[(int) $uid][$field] += $value;
            }
        };

        if ($user->can('tasks.view')) {
            $closed = Support::in(Support::taskClosed());
            $window = 'tasks.due_date between '.Support::q($from).' and '.Support::q($to);

            $q->tasks()
                ->whereNotNull('tasks.assignee_user_id')
                ->whereNotIn('tasks.status', Support::taskClosed())
                ->selectRaw(
                    'tasks.assignee_user_id as uid, count(*) as open_tasks, '
                    .'sum(case when tasks.due_date < '.Support::q($today).' then 1 else 0 end) as overdue, '
                    ."sum(case when {$window} then 1 else 0 end) as due, "
                    ."sum(case when {$window} then coalesce(tasks.estimated_hours, 0) else 0 end) as hours, "
                    ."sum(case when {$window} and tasks.estimated_hours is null then 1 else 0 end) as unestimated"
                )
                ->groupBy('tasks.assignee_user_id')
                ->get()
                ->each(fn ($row) => $add($row->uid, [
                    'open' => (int) $row->open_tasks, 'overdue' => (int) $row->overdue, 'due' => (int) $row->due,
                    'hours' => (float) $row->hours, 'unestimated' => (int) $row->unestimated,
                ]));
        }

        if ($user->can('weekly_plans.view')) {
            $open = function () use ($q, $ctx) {
                $query = $q->commitments()->whereNotIn('weekly_commitments.status', Support::commitmentClosed());

                if ($ctx->hasPeriod()) {
                    $query->where('weekly_plans.period_start', '<=', $ctx->toDate())->where('weekly_plans.period_end', '>=', $ctx->fromDate());
                }

                return $query;
            };

            $open()
                ->whereNotNull('weekly_commitments.assignee_user_id')
                ->selectRaw('weekly_commitments.assignee_user_id as uid, count(*) as c, sum(coalesce(weekly_commitments.estimated_hours, 0)) as hours')
                ->groupBy('weekly_commitments.assignee_user_id')
                ->get()
                ->each(fn ($row) => $add($row->uid, ['commitments' => (int) $row->c, 'commit_hours' => (float) $row->hours]));

            // Extra assignees of a shared commitment (the primary assignee is counted above).
            DB::table('weekly_commitment_assignees as a')
                ->join('weekly_commitments as wc', 'wc.id', '=', 'a.weekly_commitment_id')
                ->whereIn('a.weekly_commitment_id', $open()->select('weekly_commitments.id'))
                ->whereRaw('(wc.assignee_user_id is null or wc.assignee_user_id <> a.user_id)')
                ->selectRaw('a.user_id as uid, count(*) as c, sum(coalesce(wc.estimated_hours, 0)) as hours')
                ->groupBy('a.user_id')
                ->get()
                ->each(fn ($row) => $add($row->uid, ['commitments' => (int) $row->c, 'commit_hours' => (float) $row->hours]));
        }

        if ($user->can('tickets.view')) {
            $q->tickets()
                ->whereNotNull('tickets.owner_user_id')
                ->whereNotIn('tickets.status', Support::ticketClosed())
                ->selectRaw('tickets.owner_user_id as uid, count(*) as c')
                ->groupBy('tickets.owner_user_id')
                ->get()
                ->each(fn ($row) => $add($row->uid, ['tickets' => (int) $row->c]));
        }

        if ($user->can('meetings.view')) {
            $meetingIds = $ctx->applyPeriod($q->meetings()->where('meetings.status', '<>', 'cancelled'), 'meetings.starts_at', true)
                ->select('meetings.id');

            DB::table('meeting_participants as mp')
                ->whereIn('mp.meeting_id', $meetingIds)
                ->selectRaw('mp.user_id as uid, count(*) as c')
                ->groupBy('mp.user_id')
                ->get()
                ->each(fn ($row) => $add($row->uid, ['meetings' => (int) $row->c]));
        }

        if ($user->can('employees.view')) {
            $q->employees()
                ->whereNotNull('employee_profiles.user_id')
                ->where('employee_profiles.employment_status', 'active')
                ->pluck('employee_profiles.user_id')
                ->each(function ($uid) use (&$people, $blank): void {
                    $people[(int) $uid] ??= $blank();
                });
        }

        $uids = array_keys($people);
        $names = Support::userNames($uids);
        $profiles = $uids === [] ? collect() : DB::table('employee_profiles')
            ->whereIn('user_id', $uids)
            ->whereNull('deleted_at')
            ->get(['id', 'user_id', 'organizational_unit_id'])
            ->keyBy('user_id');
        $units = Support::unitNames($profiles->pluck('organizational_unit_id'));

        $weeks = max(1, $ctx->periodDays() / 7);
        $capacity = (float) config('reports.capacity_hours_per_week', 40) * $weeks;
        $threshold = (array) config('reports.workload_thresholds', []);
        $under = (float) ($threshold['under'] ?? 0.5);
        $high = (float) ($threshold['high'] ?? 0.9);
        $over = (float) ($threshold['overloaded'] ?? 1.1);

        $rows = [];
        $levels = ['Overloaded' => 0, 'High' => 0, 'Balanced' => 0, 'Under-used' => 0, 'No planned work' => 0];

        foreach ($people as $uid => $p) {
            $load = $p['hours'] + $p['commit_hours'];
            $utilisation = $capacity > 0 ? $load / $capacity : 0.0;
            $hasWork = $p['due'] > 0 || $p['commitments'] > 0;

            $level = match (true) {
                ! $hasWork && $p['open'] === 0 => 'No planned work',
                $utilisation >= $over => 'Overloaded',
                $utilisation >= $high => 'High',
                $utilisation < $under => 'Under-used',
                default => 'Balanced',
            };

            $levels[$level]++;
            $profile = $profiles->get($uid);

            $rows[] = [
                '_sort' => $utilisation,
                'person' => $profile ? Support::link($names[$uid] ?? 'User #'.$uid, '/employees/'.$profile->id) : ($names[$uid] ?? 'User #'.$uid),
                'unit' => $profile ? ($units[(int) $profile->organizational_unit_id] ?? '—') : '—',
                'open' => $p['open'],
                'overdue' => $p['overdue'],
                'due' => $p['due'],
                'hours' => round($p['hours'], 1),
                'unestimated' => $p['unestimated'],
                'commitments' => $p['commitments'],
                'commit_hours' => round($p['commit_hours'], 1),
                'tickets' => $p['tickets'],
                'meetings' => $p['meetings'],
                'utilisation' => round($utilisation * 100).'%',
                'level' => $level,
            ];
        }

        usort($rows, fn (array $a, array $b) => $b['_sort'] <=> $a['_sort']);
        $truncated = count($rows) > $ctx->limit;
        $rows = array_map(function (array $row): array {
            unset($row['_sort']);

            return $row;
        }, array_slice($rows, 0, $ctx->limit));

        $r = ReportResult::make()
            ->card('People covered', count($people))
            ->card('Overloaded', $levels['Overloaded'], null, $levels['Overloaded'] > 0 ? 'bad' : 'good')
            ->card('High load', $levels['High'], null, $levels['High'] > 0 ? 'warn' : 'neutral')
            ->card('Under-used', $levels['Under-used'], null)
            ->card('Open tasks', (int) array_sum(array_column($people, 'open')))
            ->card('Overdue tasks', (int) array_sum(array_column($people, 'overdue')), null, 'warn');

        $r->section('Workload per person', [
            'person' => 'Person', 'unit' => 'Department', 'open' => 'Open tasks', 'overdue' => 'Overdue', 'due' => 'Tasks due in period',
            'hours' => 'Task hours', 'unestimated' => 'No estimate', 'commitments' => 'Open commitments', 'commit_hours' => 'Commitment hours',
            'tickets' => 'Open tickets', 'meetings' => 'Meetings', 'utilisation' => 'Load vs capacity', 'level' => 'Level',
        ], $rows, 'Load = estimated hours of open tasks due in the period plus open weekly commitments overlapping it, against '
            .(float) config('reports.capacity_hours_per_week', 40).' h per week. Work without an estimate is not counted; see "No estimate".', $truncated);

        return $r;
    }
}
