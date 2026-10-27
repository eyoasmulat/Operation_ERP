<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Illuminate\Support\Collection;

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
        return ['period', 'unit', 'project', 'user'];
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

        $projects = $q->projects()
            ->where(function ($where) use ($ctx, $hasPeriod): void {
                $where->whereNotIn('projects.status', ['completed', 'cancelled', 'draft']);

                if ($hasPeriod) {
                    $where->orWhere(fn ($done) => $done
                        ->where('projects.status', 'completed')
                        ->where('projects.actual_end_date', '>=', $ctx->fromDate())
                        ->where('projects.actual_end_date', '<=', $ctx->toDate()));
                }
            })
            ->select([
                'projects.id', 'projects.project_number', 'projects.name', 'projects.status', 'projects.organizational_unit_id',
                'projects.owner_user_id', 'projects.lead_user_id', 'projects.planned_end_date', 'projects.original_planned_end_date',
            ])
            ->orderBy('projects.project_number')
            ->limit($ctx->limit + 1)
            ->get();

        $truncated = $projects->count() > $ctx->limit;
        $projects = $projects->take($ctx->limit);
        $ids = $projects->pluck('id')->map(fn ($id) => (int) $id)->all();

        $taskStats = $this->taskStats($ctx, $ids, $user->can('tasks.view'));
        $milestones = $this->milestoneStats($ctx, $ids);
        $tickets = $user->can('tickets.view') ? $this->ticketStats($ctx, $ids) : null;
        $risks = $this->riskStats($ctx, $ids);
        $scope = $this->scopeStats($ctx, $ids);

        $people = Support::userNames($projects->flatMap(fn ($p) => [$p->lead_user_id ?: $p->owner_user_id]));
        $units = Support::unitNames($projects->pluck('organizational_unit_id'));

        $rows = [];
        $totals = ['at_risk' => 0, 'done_period' => 0, 'overdue' => 0, 'milestones_overdue' => 0];

        foreach ($projects as $p) {
            $id = (int) $p->id;
            $t = $taskStats?->get($id);
            $m = $milestones->get($id);
            $k = $tickets?->get($id);
            $s = $risks->get($id);
            $c = $scope->get($id);

            $overdue = (int) ($t->overdue ?? 0);
            $blocked = (int) ($t->blocked ?? 0);
            $milestonesOverdue = (int) ($m->overdue ?? 0);
            $highRisks = (int) ($s->high ?? 0);
            $highTickets = (int) ($k->high ?? 0);
            $pendingScope = (int) ($c->pending ?? 0);
            $pastEnd = $p->planned_end_date !== null && $p->planned_end_date < $today && $p->status !== 'completed';

            $health = match (true) {
                $p->status === 'completed' => 'Completed',
                $p->status === 'on_hold' => 'On hold',
                $p->status === 'at_risk', $milestonesOverdue > 0, $pastEnd => 'At risk',
                $overdue > 0, $blocked > 0, $highRisks > 0, $highTickets > 0, $pendingScope > 0 => 'Watch',
                default => 'On track',
            };

            if ($health === 'At risk') {
                $totals['at_risk']++;
            }

            $totals['done_period'] += (int) ($t->done_period ?? 0);
            $totals['overdue'] += $overdue;
            $totals['milestones_overdue'] += $milestonesOverdue;

            $weight = (float) ($t->weight_total ?? 0);
            $slip = Support::days($p->original_planned_end_date ?? $p->planned_end_date, $p->planned_end_date);

            $rows[] = [
                '_order' => ['At risk' => 0, 'Watch' => 1, 'On hold' => 2, 'On track' => 3, 'Completed' => 4][$health],
                'project' => Support::link($p->project_number.' · '.$p->name, '/projects/'.$p->id),
                'unit' => $units[(int) $p->organizational_unit_id] ?? '—',
                'status' => Support::statusLabel('project', $p->status),
                'lead' => $people[(int) ($p->lead_user_id ?: $p->owner_user_id)] ?? '—',
                'health' => $health,
                'progress' => $weight > 0 ? round((float) $t->weight_done / $weight * 100).'%' : '—',
                'tasks' => $t ? ((int) $t->done).' / '.((int) $t->total) : '—',
                'done_period' => $t ? (int) $t->done_period : '—',
                'overdue' => $t ? $overdue : '—',
                'blocked' => $t ? $blocked : '—',
                'milestones' => $m ? ((int) $m->done).' / '.((int) $m->total) : '—',
                'milestones_overdue' => $m ? $milestonesOverdue : '—',
                'tickets' => $k ? (int) $k->open_tickets : ($tickets === null ? '—' : 0),
                'risks' => (int) ($s->high ?? 0),
                'scope' => $pendingScope,
                'planned_end' => Support::date($p->planned_end_date),
                'slip' => $slip === null ? '—' : ($slip > 0 ? '+'.$slip : (string) $slip),
            ];
        }

        usort($rows, fn (array $a, array $b) => [$a['_order'], $a['project']['text']] <=> [$b['_order'], $b['project']['text']]);
        $rows = array_map(function (array $row): array {
            unset($row['_order']);

            return $row;
        }, $rows);

        $r = ReportResult::make()
            ->card('Projects in report', count($rows))
            ->card('Projects at risk', $totals['at_risk'], null, $totals['at_risk'] > 0 ? 'bad' : 'good')
            ->card('Tasks completed in period', $totals['done_period'], null, 'good')
            ->card('Overdue tasks', $totals['overdue'], null, $totals['overdue'] > 0 ? 'warn' : 'good')
            ->card('Overdue milestones', $totals['milestones_overdue'], null, $totals['milestones_overdue'] > 0 ? 'bad' : 'good');

        $r->section('Projects', [
            'project' => 'Project', 'unit' => 'Department', 'status' => 'Status', 'lead' => 'Lead', 'health' => 'Health',
            'progress' => 'Progress', 'tasks' => 'Tasks done', 'done_period' => 'Done in period', 'overdue' => 'Overdue',
            'blocked' => 'Blocked', 'milestones' => 'Milestones', 'milestones_overdue' => 'Milestones late',
            'tickets' => 'Open tickets', 'risks' => 'High risks', 'scope' => 'Scope changes pending',
            'planned_end' => 'Planned end', 'slip' => 'Slip (days)',
        ], $rows, 'Progress is the weighted share of completed tasks. Slip compares the planned end with the original plan. Counts are as of today except "Done in period".', $truncated);

        return $r;
    }

    /** @param  list<int>  $ids */
    private function taskStats(ReportContext $ctx, array $ids, bool $allowed): ?Collection
    {
        if (! $allowed || $ids === []) {
            return $allowed ? collect() : null;
        }

        $closed = Support::in(Support::taskClosed());

        return $this->queries($ctx)->tasks()
            ->whereIn('tasks.project_id', $ids)
            ->where('tasks.status', '<>', 'cancelled')
            ->selectRaw(
                'tasks.project_id as project_id, count(*) as total, '
                ."sum(case when tasks.status = 'completed' then 1 else 0 end) as done, "
                .'sum(tasks.progress_weight) as weight_total, '
                ."sum(case when tasks.status = 'completed' then tasks.progress_weight else 0 end) as weight_done, "
                .'sum(case when tasks.completed_at >= '.Support::q((string) $ctx->fromTs()).' and tasks.completed_at <= '.Support::q((string) $ctx->toTs()).' then 1 else 0 end) as done_period, '
                ."sum(case when tasks.status not in ({$closed}) and tasks.due_date < ".Support::q($ctx->todayDate()).' then 1 else 0 end) as overdue, '
                ."sum(case when tasks.status = 'blocked' then 1 else 0 end) as blocked"
            )
            ->groupBy('tasks.project_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->project_id);
    }

    /** @param  list<int>  $ids */
    private function milestoneStats(ReportContext $ctx, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $closed = Support::in(Support::milestoneClosed());

        return $this->queries($ctx)->milestones()
            ->whereIn('project_milestones.project_id', $ids)
            ->where('project_milestones.status', '<>', 'cancelled')
            ->selectRaw(
                'project_milestones.project_id as project_id, count(*) as total, '
                ."sum(case when project_milestones.status = 'completed' then 1 else 0 end) as done, "
                ."sum(case when project_milestones.status not in ({$closed}) and project_milestones.due_date < ".Support::q($ctx->todayDate()).' then 1 else 0 end) as overdue'
            )
            ->groupBy('project_milestones.project_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->project_id);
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
                .'sum(case when tickets.severity in ('.Support::in(Support::highSeverity()).') then 1 else 0 end) as high'
            )
            ->groupBy('tickets.project_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->project_id);
    }

    /** @param  list<int>  $ids */
    private function riskStats(ReportContext $ctx, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $threshold = (int) config('reports.risk.high_score', 15);

        return $this->queries($ctx)->risks()
            ->whereIn('project_risks.project_id', $ids)
            ->whereNotIn('project_risks.status', Support::riskClosed())
            ->selectRaw("project_risks.project_id as project_id, sum(case when project_risks.probability * project_risks.impact >= {$threshold} then 1 else 0 end) as high")
            ->groupBy('project_risks.project_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->project_id);
    }

    /** @param  list<int>  $ids */
    private function scopeStats(ReportContext $ctx, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return $this->queries($ctx)->scopeChanges()
            ->whereIn('project_scope_changes.project_id', $ids)
            ->where('project_scope_changes.status', 'pending')
            ->selectRaw('project_scope_changes.project_id as project_id, count(*) as pending')
            ->groupBy('project_scope_changes.project_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->project_id);
    }
}
