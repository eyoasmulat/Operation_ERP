<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Illuminate\Support\Facades\DB;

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

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $today = $ctx->todayDate();
        $closed = Support::taskClosed();
        $cap = (int) config('reports.aggregate_limit', 50000);

        $tasks = $ctx->applyPeriod($q->tasks()->where('tasks.status', '<>', 'cancelled'), 'tasks.due_date')
            ->select('tasks.id', 'tasks.assignee_user_id', 'tasks.project_id', 'tasks.status', 'tasks.due_date', 'tasks.original_due_date', 'tasks.completed_at')
            ->limit($cap + 1)
            ->get();

        $capped = $tasks->count() > $cap;
        $tasks = $tasks->take($cap);

        $blank = fn (): array => ['total' => 0, 'completed' => 0, 'on_time' => 0, 'late' => 0, 'open' => 0, 'overdue' => 0, 'delays' => []];
        $all = $blank();
        $allOnTimeOriginal = 0;
        $byUser = [];
        $byProject = [];
        $lateIds = [];
        $overdueIds = [];

        foreach ($tasks as $t) {
            $completed = $t->status === 'completed';
            $open = ! in_array($t->status, $closed, true);
            $delay = null;
            $overdue = false;

            if ($completed && $t->completed_at !== null) {
                $delay = max(0, (int) Support::days($t->due_date, $t->completed_at));

                if ((int) Support::days($t->original_due_date ?? $t->due_date, $t->completed_at) <= 0) {
                    $allOnTimeOriginal++;
                }
            } elseif ($open && $t->due_date < $today) {
                $overdue = true;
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

            if ($delay !== null && $delay > 0) {
                $lateIds[(int) $t->id] = $delay;
            }

            if ($overdue) {
                $overdueIds[(int) $t->id] = (int) Support::days($t->due_date, $today);
            }
        }

        $r = ReportResult::make()->skipSectionCharts()
            ->card('Completion rate', Support::pct($all['completed'], $all['total']), $all['completed'].' completed', 'good')
            ->card('Completed on time', Support::pct($all['on_time'], $all['completed']), 'Against the current deadline')
            ->card('Completed on time (original deadline)', Support::pct($allOnTimeOriginal, $all['completed']), 'Shows the effect of approved extensions')
            ->chart('Tasks', [
                ['key' => 'due', 'label' => 'Due', 'value' => $all['total']],
                ['key' => 'completed', 'label' => 'Completed', 'value' => $all['completed']],
                ['key' => 'on_time', 'label' => 'On time', 'value' => $all['on_time']],
                ['key' => 'late', 'label' => 'Late', 'value' => $all['late']],
                ['key' => 'open', 'label' => 'Still open', 'value' => $all['open']],
                ['key' => 'overdue', 'label' => 'Open and overdue', 'value' => $all['overdue']],
            ])
            ->chart('Completed and still open', [
                ['key' => 'completed', 'label' => 'Completed', 'value' => $all['completed']],
                ['key' => 'open', 'label' => 'Still open', 'value' => $all['open']],
            ], 'donut')
            ->note(''.Support::avg($all['delays']).' .');

        $userNames = Support::userNames(array_keys($byUser));
        $userRows = [];

        foreach ($byUser as $id => $b) {
            $userRows[] = $this->row($id === 0 ? 'Unassigned' : ($userNames[$id] ?? 'User #'.$id), $b);
        }

        usort($userRows, fn (array $a, array $b) => strcasecmp((string) $a['name'], (string) $b['name']));

        $projectRows = [];
        $projects = $byProject === [] ? collect() : DB::table('projects')
            ->whereIn('id', array_keys($byProject))
            ->get(['id', 'project_number', 'name'])
            ->keyBy('id');

        foreach ($byProject as $id => $b) {
            $label = $id === 0 ? 'No project' : (isset($projects[$id]) ? $projects[$id]->project_number.' · '.$projects[$id]->name : 'Project #'.$id);
            $projectRows[] = $this->row($label, $b);
        }

        usort($projectRows, fn (array $a, array $b) => strcasecmp((string) $a['name'], (string) $b['name']));

        $columns = [
            'total' => 'Tasks due', 'completed' => 'Completed', 'on_time' => 'On time', 'late' => 'Late', 'open' => 'Still open',
            'overdue' => 'Open and overdue', 'completion' => 'Completion', 'punctuality' => 'On-time rate', 'avg_delay' => 'Avg delay (days)',
        ];

        $r->section('By assignee', ['name' => 'Assignee', ...$columns], $userRows);
        $r->section('By project', ['name' => 'Project', ...$columns], $projectRows);

        arsort($lateIds);
        arsort($overdueIds);

        if ($lateIds !== []) {
            $this->taskSection($r, 'Completed late', $q->tasks()->whereIn('tasks.id', array_slice(array_keys($lateIds), 0, $ctx->limit)), $ctx, 'Sorted by deadline.');
        }

        if ($overdueIds !== []) {
            $this->taskSection($r, 'Still open and overdue', $q->tasks()->whereIn('tasks.id', array_slice(array_keys($overdueIds), 0, $ctx->limit)), $ctx);
        }

        if ($capped) {
            $r->note('More than '.number_format($cap).' tasks matched; the figures cover the first '.number_format($cap).'. Narrow the period or filters.');
        }

        return $r;
    }

    /**
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private function row(string $name, array $b): array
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
            'avg_delay' => Support::avg($b['delays']),
        ];
    }
}
