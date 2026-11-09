<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\CarbonImmutable;

/** Management view across modules. A section appears only when the reader may see that module. */
final class MonthlyManagementReport extends Report
{
    public function key(): string
    {
        return 'monthly-management';
    }

    public function title(): string
    {
        return 'Monthly management report';
    }

    public function description(): string
    {
        return 'Projects, tasks, tickets, weekly delivery, CRM and people for the month, with the previous month alongside.';
    }

    public function group(): string
    {
        return 'Management';
    }

    public function filters(): array
    {
        return ['period', 'unit'];
    }

    public function defaultPreset(): string
    {
        return 'last_month';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $user = $ctx->user;
        $today = $ctx->todayDate();
        $previous = $ctx->previousPeriod();
        $r = ReportResult::make()->barCharts();

        $delta = function (int|float $now, int|float|null $before): ?string {
            if ($before === null) {
                return null;
            }

            $diff = $now - $before;

            return 'Previous period: '.$before.' ('.($diff >= 0 ? '+' : '').$diff.')';
        };

        if ($user->can('projects.view')) {
            $byStatus = $q->projects()->selectRaw('projects.status as status, count(*) as c')->groupBy('projects.status')->get();
            $counts = $byStatus->pluck('c', 'status')->map(fn ($c) => (int) $c)->all();
            $completed = $ctx->applyPeriod($q->projects()->where('projects.status', 'completed'), 'projects.actual_end_date')->count();
            $pastEnd = $q->projects()->whereNotIn('projects.status', ['completed', 'cancelled', 'draft'])->where('projects.planned_end_date', '<', $today)->count();

            $r->chart('Projects', [
                ['key' => 'active', 'label' => 'Active', 'value' => (int) ($counts['active'] ?? 0)],
                ['key' => 'at_risk', 'label' => 'At risk', 'value' => (int) ($counts['at_risk'] ?? 0)],
                ['key' => 'completed', 'label' => 'Completed', 'value' => $completed],
                ['key' => 'overdue', 'label' => 'Past planned end', 'value' => $pastEnd],
            ]);

            $r->section('Projects by status', ['status' => 'Status', 'count' => 'Projects'], $byStatus->map(fn ($s) => [
                'status' => Support::statusLabel('project', $s->status), 'count' => (int) $s->c,
            ])->all());

            $attention = $q->projects()
                ->where(fn ($w) => $w->where('projects.status', 'at_risk')
                    ->orWhere(fn ($x) => $x->whereNotIn('projects.status', ['completed', 'cancelled', 'draft'])->where('projects.planned_end_date', '<', $today)))
                ->select('projects.id', 'projects.project_number', 'projects.name', 'projects.status', 'projects.planned_end_date', 'projects.owner_user_id', 'projects.lead_user_id')
                ->orderBy('projects.planned_end_date')
                ->limit($ctx->limit)
                ->get();
            $names = Support::userNames($attention->map(fn ($p) => $p->lead_user_id ?: $p->owner_user_id));

            $r->section('Projects needing attention', ['project' => 'Project', 'status' => 'Status', 'lead' => 'Lead', 'end' => 'Planned end', 'late' => 'Days past end'], $attention->map(fn ($p) => [
                'project' => Support::link($p->project_number.' · '.$p->name, '/projects/'.$p->id),
                'status' => Support::statusLabel('project', $p->status),
                'lead' => $names[(int) ($p->lead_user_id ?: $p->owner_user_id)] ?? '—',
                'end' => Support::date($p->planned_end_date),
                'late' => max(0, (int) Support::days($p->planned_end_date, $today)),
            ])->all(), 'At-risk projects and open projects past their planned end.');
        }

        if ($user->can('tasks.view')) {
            $closed = Support::taskClosed();
            $created = $ctx->applyPeriod($q->tasks(), 'tasks.created_at', true)->count();
            $done = $ctx->applyPeriod($q->tasks(), 'tasks.completed_at', true)->count();
            $doneBefore = $previous ? $this->between($q->tasks(), 'tasks.completed_at', $previous)->count() : null;
            $overdue = $q->tasks()->whereNotIn('tasks.status', $closed)->where('tasks.due_date', '<', $today)->count();

            $onTime = 0;
            $finished = 0;

            foreach ($ctx->applyPeriod($q->tasks(), 'tasks.completed_at', true)->limit((int) config('reports.aggregate_limit', 50000))->get(['tasks.due_date', 'tasks.completed_at']) as $t) {
                $finished++;
                $onTime += (int) Support::days($t->due_date, $t->completed_at) <= 0 ? 1 : 0;
            }

            $r->chart('Tasks', [
                ['key' => 'active', 'label' => 'Created', 'value' => $created],
                ['key' => 'completed', 'label' => 'Completed', 'value' => $done],
                ['key' => 'overdue', 'label' => 'Overdue now', 'value' => $overdue],
            ]);
            $r->card('Completed on time', Support::pct($onTime, $finished), $onTime.' of '.$finished.($doneBefore === null ? '' : ' · '.$delta($done, $doneBefore)));
        }

        if ($user->can('tickets.view')) {
            $opened = $ctx->applyPeriod($q->tickets(), 'tickets.reported_on')->count();
            $openedBefore = $previous ? $q->tickets()->where('tickets.reported_on', '>=', $previous[0]->toDateString())->where('tickets.reported_on', '<=', $previous[1]->toDateString())->count() : null;
            $resolved = $ctx->applyPeriod($q->tickets(), 'tickets.resolved_at', true)->count();
            $openNow = $q->tickets()->whereNotIn('tickets.status', Support::ticketClosed())->count();
            $high = $q->tickets()->whereNotIn('tickets.status', Support::ticketClosed())->whereIn('tickets.severity', Support::highSeverity())->count();

            $r->chart('Tickets', [
                ['key' => 'active', 'label' => 'Opened', 'value' => $opened],
                ['key' => 'resolved', 'label' => 'Resolved', 'value' => $resolved],
                ['key' => 'open', 'label' => 'Open now', 'value' => $openNow],
                ['key' => 'critical', 'label' => 'High severity', 'value' => $high],
            ]);

            if ($openedBefore !== null) {
                $r->note('Tickets opened in the previous period: '.$openedBefore.' ('.($opened - $openedBefore >= 0 ? '+' : '').($opened - $openedBefore).').');
            }
        }

        if ($user->can('weekly_plans.view') && $ctx->hasPeriod()) {
            $row = $q->commitments()
                ->where('weekly_plans.period_start', '<=', $ctx->toDate())
                ->where('weekly_plans.period_end', '>=', $ctx->fromDate())
                ->selectRaw(
                    'count(*) as planned, '
                    .'sum(case when weekly_commitments.status in ('.Support::in(Support::commitmentDelivered()).') then 1 else 0 end) as delivered, '
                    .'sum(case when weekly_commitments.status in ('.Support::in(Support::commitmentMissed()).') then 1 else 0 end) as missed'
                )
                ->first();

            $r->card('Weekly commitment delivery', Support::pct((int) ($row->delivered ?? 0), (int) ($row->planned ?? 0)), ((int) ($row->planned ?? 0)).' planned, '.((int) ($row->missed ?? 0)).' missed');
        }

        if ($user->can('crm_opportunities.view')) {
            $won = $ctx->applyPeriod($q->opportunities()->whereNotNull('opportunities.won_at'), 'opportunities.won_at', true)
                ->selectRaw('opportunities.currency as currency, count(*) as c, sum(opportunities.estimated_amount) as amount')->groupBy('opportunities.currency')->get();
            $openValue = $q->opportunities()->whereNull('opportunities.won_at')->whereNull('opportunities.lost_at')
                ->selectRaw('opportunities.currency as currency, count(*) as c, sum(opportunities.estimated_amount) as amount')->groupBy('opportunities.currency')->get();

            $r->card('Deals won', (int) $won->sum('c'), $won->map(fn ($w) => Support::money($w->amount).' '.$w->currency)->implode(', ') ?: 'None', 'good')
                ->card('Open pipeline', (int) $openValue->sum('c'), $openValue->map(fn ($w) => Support::money($w->amount).' '.$w->currency)->implode(', ') ?: 'None');
        }

        if ($user->can('reports.view_hr') && $user->can('employees.view')) {
            $active = $q->employees()->where('employee_profiles.employment_status', 'active')->count();
            $joined = $ctx->applyPeriod($q->employees(), 'employee_profiles.start_date')->count();
            $left = $ctx->applyPeriod($q->employees(), 'employee_profiles.end_date')->count();

            $r->card('Active headcount', $active, $joined.' joined, '.$left.' left in period');
        }

        if (! $r->hasContent()) {
            $r->note('Your role does not include access to any module covered by this report.');
        } else {
            $r->note('Open the dedicated reports for the detail behind each figure. Previous period means the period of the same length directly before the selected one.');
        }

        return $r;
    }

    /** @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range */
    private function between($query, string $column, array $range)
    {
        return $query->where($column, '>=', $range[0]->format('Y-m-d').' 00:00:00')->where($column, '<=', $range[1]->format('Y-m-d').' 23:59:59');
    }
}
