<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;

final class ProjectMilestoneReport extends Report
{
    private const ORDER = ['Overdue' => 0, 'Due soon' => 1, 'Upcoming' => 2, 'No date' => 3, 'Completed late' => 4, 'Completed on time' => 5, 'Cancelled' => 6];

    public function key(): string
    {
        return 'project-milestones';
    }

    public function title(): string
    {
        return 'Project milestone report';
    }

    public function description(): string
    {
        return 'Every milestone with its due date, outcome, linked deliverables and tasks: what is late, what is coming, what finished on time.';
    }

    public function group(): string
    {
        return 'Delivery';
    }

    public function requires(): array
    {
        return ['projects.view'];
    }

    public function defaultPreset(): string
    {
        return 'all';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $today = $ctx->todayDate();
        $soon = $ctx->today->addDays((int) config('reports.due_soon_days', 7))->toDateString();
        $closed = Support::milestoneClosed();

        $rows = $ctx->applyPeriod($q->milestones(), 'project_milestones.due_date')
            ->join('projects', 'projects.id', '=', 'project_milestones.project_id')
            ->select(
                'project_milestones.id', 'project_milestones.title', 'project_milestones.status', 'project_milestones.due_date',
                'project_milestones.completed_at', 'projects.id as project_id', 'projects.project_number', 'projects.name as project_name',
                'projects.owner_user_id', 'projects.lead_user_id'
            )
            ->orderBy('project_milestones.due_date')
            ->limit($ctx->limit + 1)
            ->get();

        $truncated = $rows->count() > $ctx->limit;
        $rows = $rows->take($ctx->limit);
        $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();

        $deliverables = $ids === [] ? collect() : $q->deliverables()
            ->whereIn('project_deliverables.milestone_id', $ids)
            ->selectRaw(
                'project_deliverables.milestone_id as milestone_id, count(*) as total, '
                .'sum(case when project_deliverables.status in ('.Support::in(Support::deliverableDone()).') then 1 else 0 end) as done'
            )
            ->groupBy('project_deliverables.milestone_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->milestone_id);

        $tasks = $ids === [] || ! $ctx->user->can('tasks.view') ? collect() : $q->tasks()
            ->whereIn('tasks.milestone_id', $ids)
            ->where('tasks.status', '<>', 'cancelled')
            ->selectRaw("tasks.milestone_id as milestone_id, count(*) as total, sum(case when tasks.status = 'completed' then 1 else 0 end) as done")
            ->groupBy('tasks.milestone_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->milestone_id);

        $people = Support::userNames($rows->map(fn ($m) => $m->lead_user_id ?: $m->owner_user_id));
        $counts = array_fill_keys(array_keys(self::ORDER), 0);
        $out = [];

        foreach ($rows as $m) {
            $class = match (true) {
                $m->status === 'cancelled' => 'Cancelled',
                $m->status === 'completed' => $m->due_date !== null && $m->completed_at !== null && substr($m->completed_at, 0, 10) > substr($m->due_date, 0, 10)
                    ? 'Completed late' : 'Completed on time',
                $m->due_date === null => 'No date',
                $m->due_date < $today => 'Overdue',
                $m->due_date <= $soon => 'Due soon',
                default => 'Upcoming',
            };

            $counts[$class]++;
            $d = $deliverables->get((int) $m->id);
            $t = $tasks->get((int) $m->id);

            $days = match ($class) {
                'Overdue' => Support::days($m->due_date, $today),
                'Completed late' => Support::days($m->due_date, $m->completed_at),
                'Due soon', 'Upcoming' => Support::days($today, $m->due_date),
                default => null,
            };

            $out[] = [
                '_order' => self::ORDER[$class],
                'project' => Support::link($m->project_number.' · '.$m->project_name, '/projects/'.$m->project_id),
                'title' => $m->title,
                'lead' => $people[(int) ($m->lead_user_id ?: $m->owner_user_id)] ?? '—',
                'due' => Support::date($m->due_date),
                'status' => Support::humanize($m->status),
                'outcome' => $class,
                'completed' => Support::date($m->completed_at),
                'days' => $days === null ? '—' : match ($class) {
                    'Overdue', 'Completed late' => $days.' late',
                    default => 'in '.$days,
                },
                'deliverables' => $d ? ((int) $d->done).' / '.((int) $d->total) : '—',
                'tasks' => $t ? ((int) $t->done).' / '.((int) $t->total) : '—',
            ];
        }

        usort($out, fn (array $a, array $b) => $a['_order'] <=> $b['_order']);
        $out = array_map(function (array $row): array {
            unset($row['_order']);

            return $row;
        }, $out);

        $finished = $counts['Completed late'] + $counts['Completed on time'];

        $r = ReportResult::make()
            ->card('Milestones', count($out))
            ->card('Overdue', $counts['Overdue'], null, $counts['Overdue'] > 0 ? 'bad' : 'good')
            ->card('Due soon', $counts['Due soon'], 'Within '.(int) config('reports.due_soon_days', 7).' days', $counts['Due soon'] > 0 ? 'warn' : 'neutral')
            ->card('Upcoming', $counts['Upcoming'])
            ->card('Completed on time', Support::pct($counts['Completed on time'], $finished), $counts['Completed on time'].' of '.$finished, 'good')
            ->card('Completed late', $counts['Completed late'], null, $counts['Completed late'] > 0 ? 'warn' : 'good');

        $r->section('Milestones', [
            'project' => 'Project', 'title' => 'Milestone', 'lead' => 'Project lead', 'due' => 'Due', 'status' => 'Status', 'outcome' => 'Outcome',
            'completed' => 'Completed on', 'days' => 'Timing', 'deliverables' => 'Deliverables done', 'tasks' => 'Tasks done',
        ], $out, 'Overdue first, then due soon and upcoming, then finished milestones. Filter the period to narrow by due date.', $truncated);

        return $r;
    }
}
