<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;

final class OverdueWorkReport extends Report
{
    public function key(): string
    {
        return 'overdue-work';
    }

    public function title(): string
    {
        return 'Overdue work report';
    }

    public function description(): string
    {
        return 'Everything past its date as of today: tasks, weekly commitments, milestones, deliverables, meeting actions and tickets.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function filters(): array
    {
        return ['unit', 'project', 'user'];
    }

    public function defaultPreset(): string
    {
        return 'all';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $user = $ctx->user;
        $today = $ctx->todayDate();
        $r = ReportResult::make()->skipSectionCharts();
        $kinds = [];

        if ($user->can('tasks.view')) {
            $open = fn () => $q->tasks()->whereNotIn('tasks.status', Support::taskClosed())->where('tasks.due_date', '<', $today);

            $buckets = ['1–7 days' => 0, '8–30 days' => 0, 'Over 30 days' => 0];
            $total = 0;

            foreach ($open()->limit((int) config('reports.aggregate_limit', 50000))->pluck('tasks.due_date') as $due) {
                $late = (int) Support::days($due, $today);
                $total++;
                $buckets[$late <= 7 ? '1–7 days' : ($late <= 30 ? '8–30 days' : 'Over 30 days')]++;
            }

            $r->chart('How late the tasks are', [
                ['key' => 'low', 'label' => '1–7 days', 'value' => $buckets['1–7 days']],
                ['key' => 'medium', 'label' => '8–30 days', 'value' => $buckets['8–30 days']],
                ['key' => 'overdue', 'label' => 'Over 30 days', 'value' => $buckets['Over 30 days']],
            ], 'donut');
            $kinds[] = ['key' => 'tasks', 'label' => 'Tasks', 'value' => $total];

            $this->taskSection($r, 'Overdue tasks', $open(), $ctx, 'Oldest deadline first.');
        }

        if ($user->can('weekly_plans.view')) {
            $rows = $q->commitments()
                ->whereNotNull('weekly_commitments.due_date')
                ->where('weekly_commitments.due_date', '<', $today)
                ->whereNotIn('weekly_commitments.status', Support::commitmentClosed())
                ->select('weekly_commitments.id', 'weekly_commitments.title', 'weekly_commitments.status', 'weekly_commitments.due_date', 'weekly_commitments.assignee_user_id', 'weekly_plans.id as plan_id', 'weekly_plans.plan_number')
                ->orderBy('weekly_commitments.due_date')
                ->limit($ctx->limit + 1)
                ->get();

            $truncated = $rows->count() > $ctx->limit;
            $rows = $rows->take($ctx->limit);
            $names = Support::userNames($rows->pluck('assignee_user_id'));

            $kinds[] = ['key' => 'commitments', 'label' => 'Commitments', 'value' => $rows->count()];
            $r->section('Overdue weekly commitments', [
                'plan' => 'Plan', 'title' => 'Commitment', 'assignee' => 'Assignee', 'status' => 'Status', 'due' => 'Due', 'late' => 'Days late',
            ], $rows->map(fn ($c) => [
                'plan' => Support::link((string) $c->plan_number, '/weekly-plans/'.$c->plan_id),
                'title' => $c->title,
                'assignee' => $c->assignee_user_id ? ($names[(int) $c->assignee_user_id] ?? '—') : 'Unassigned',
                'status' => Support::humanize($c->status),
                'due' => Support::date($c->due_date),
                'late' => (int) Support::days($c->due_date, $today),
            ])->all(), null, $truncated);
        }

        if ($user->can('projects.view')) {
            $rows = $q->milestones()
                ->join('projects', 'projects.id', '=', 'project_milestones.project_id')
                ->whereNotIn('project_milestones.status', Support::milestoneClosed())
                ->whereNotNull('project_milestones.due_date')
                ->where('project_milestones.due_date', '<', $today)
                ->select('project_milestones.title', 'project_milestones.status', 'project_milestones.due_date', 'projects.id as project_id', 'projects.project_number', 'projects.name as project_name', 'projects.owner_user_id', 'projects.lead_user_id')
                ->orderBy('project_milestones.due_date')
                ->limit($ctx->limit + 1)
                ->get();

            $truncated = $rows->count() > $ctx->limit;
            $rows = $rows->take($ctx->limit);
            $names = Support::userNames($rows->map(fn ($m) => $m->lead_user_id ?: $m->owner_user_id));

            $kinds[] = ['key' => 'milestones', 'label' => 'Milestones', 'value' => $rows->count()];
            $r->section('Overdue project milestones', [
                'project' => 'Project', 'title' => 'Milestone', 'lead' => 'Project lead', 'status' => 'Status', 'due' => 'Due', 'late' => 'Days late',
            ], $rows->map(fn ($m) => [
                'project' => Support::link($m->project_number.' · '.$m->project_name, '/projects/'.$m->project_id),
                'title' => $m->title,
                'lead' => $names[(int) ($m->lead_user_id ?: $m->owner_user_id)] ?? '—',
                'status' => Support::humanize($m->status),
                'due' => Support::date($m->due_date),
                'late' => (int) Support::days($m->due_date, $today),
            ])->all(), null, $truncated);

            $rows = $q->deliverables()
                ->join('projects', 'projects.id', '=', 'project_deliverables.project_id')
                ->whereNotIn('project_deliverables.status', Support::deliverableDone())
                ->whereNotNull('project_deliverables.due_date')
                ->where('project_deliverables.due_date', '<', $today)
                ->select('project_deliverables.title', 'project_deliverables.status', 'project_deliverables.due_date', 'projects.id as project_id', 'projects.project_number', 'projects.name as project_name')
                ->orderBy('project_deliverables.due_date')
                ->limit($ctx->limit + 1)
                ->get();

            $truncated = $rows->count() > $ctx->limit;
            $rows = $rows->take($ctx->limit);

            $kinds[] = ['key' => 'deliverables', 'label' => 'Deliverables', 'value' => $rows->count()];
            $r->section('Overdue project deliverables', [
                'project' => 'Project', 'title' => 'Deliverable', 'status' => 'Status', 'due' => 'Due', 'late' => 'Days late',
            ], $rows->map(fn ($d) => [
                'project' => Support::link($d->project_number.' · '.$d->project_name, '/projects/'.$d->project_id),
                'title' => $d->title,
                'status' => Support::humanize($d->status),
                'due' => Support::date($d->due_date),
                'late' => (int) Support::days($d->due_date, $today),
            ])->all(), null, $truncated);
        }

        if ($user->can('meetings.view')) {
            $rows = $q->actionItems()
                ->whereNotIn('meeting_action_items.status', Support::actionClosed())
                ->whereNotNull('meeting_action_items.due_date')
                ->where('meeting_action_items.due_date', '<', $today)
                ->select('meeting_action_items.title', 'meeting_action_items.status', 'meeting_action_items.due_date', 'meeting_action_items.owner_user_id', 'meetings.id as meeting_id', 'meetings.meeting_number')
                ->orderBy('meeting_action_items.due_date')
                ->limit($ctx->limit + 1)
                ->get();

            $truncated = $rows->count() > $ctx->limit;
            $rows = $rows->take($ctx->limit);
            $names = Support::userNames($rows->pluck('owner_user_id'));

            $kinds[] = ['key' => 'actions', 'label' => 'Actions', 'value' => $rows->count()];
            $r->section('Overdue meeting action items', [
                'meeting' => 'Meeting', 'title' => 'Action', 'owner' => 'Owner', 'status' => 'Status', 'due' => 'Due', 'late' => 'Days late',
            ], $rows->map(fn ($a) => [
                'meeting' => Support::link((string) $a->meeting_number, '/meetings/'.$a->meeting_id),
                'title' => $a->title,
                'owner' => $a->owner_user_id ? ($names[(int) $a->owner_user_id] ?? '—') : 'No owner',
                'status' => Support::humanize($a->status),
                'due' => Support::date($a->due_date),
                'late' => (int) Support::days($a->due_date, $today),
            ])->all(), null, $truncated);
        }

        if ($user->can('tickets.view')) {
            $query = $q->tickets()
                ->whereNotIn('tickets.status', Support::ticketClosed())
                ->whereNotNull('tickets.target_resolution_on')
                ->where('tickets.target_resolution_on', '<', $today);

            $kinds[] = ['key' => 'tickets', 'label' => 'Tickets', 'value' => (clone $query)->count()];
            $this->ticketSection($r, 'Tickets past their target resolution date', $query, $ctx);
        }

        if ($kinds !== []) {
            $r->chart('Overdue by type', $kinds, 'column');
        }

        if (! $r->hasContent()) {
            $r->note('Your role does not include access to any module covered by this report.');
        }

        return $r;
    }
}
