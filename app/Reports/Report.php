<?php

namespace App\Reports;

use App\Models\User;
use Illuminate\Database\Query\Builder;

/**
 * A report definition. It declares what it is called, who may run it and which filters it
 * understands, and builds a ReportResult from access-scoped queries (see ReportQueries).
 */
abstract class Report
{
    /** Table columns shared by every task list. */
    protected const TASK_COLUMNS = [
        'number' => 'Task',
        'title' => 'Title',
        'project' => 'Project',
        'assignee' => 'Assignee',
        'status' => 'Status',
        'priority' => 'Priority',
        'due' => 'Due',
        'late' => 'Days late',
    ];

    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function description(): string;

    abstract public function run(ReportContext $ctx): ReportResult;

    /** Heading under which the report is listed. */
    public function group(): string
    {
        return 'Operations';
    }

    /**
     * Permissions the person needs on top of reports.view. Data scope is applied separately,
     * through ReportQueries.
     *
     * @return list<string>
     */
    public function requires(): array
    {
        return [];
    }

    /**
     * Filters the report understands: period, date, unit, project, user.
     *
     * @return list<string>
     */
    public function filters(): array
    {
        return ['period', 'unit', 'project', 'user'];
    }

    public function defaultPreset(): string
    {
        return 'this_month';
    }

    public function availableTo(User $user): bool
    {
        if (! $user->can('reports.view')) {
            return false;
        }

        foreach ($this->requires() as $permission) {
            if (! $user->can($permission)) {
                return false;
            }
        }

        return true;
    }

    protected function queries(ReportContext $ctx): ReportQueries
    {
        return new ReportQueries($ctx);
    }

    /**
     * A task list section. The query comes from ReportQueries::tasks() (already access-scoped).
     */
    protected function taskSection(
        ReportResult $result,
        string $title,
        Builder $query,
        ReportContext $ctx,
        ?string $description = null,
        string $direction = 'asc',
    ): void {
        $rows = $query
            ->leftJoin('projects', 'projects.id', '=', 'tasks.project_id')
            ->select([
                'tasks.id', 'tasks.task_number', 'tasks.title', 'tasks.status', 'tasks.priority',
                'tasks.due_date', 'tasks.completed_at', 'tasks.assignee_user_id',
                'projects.project_number', 'projects.name as project_name',
            ])
            ->orderBy('tasks.due_date', $direction)
            ->orderBy('tasks.id')
            ->limit($ctx->limit + 1)
            ->get();

        $truncated = $rows->count() > $ctx->limit;
        $rows = $rows->take($ctx->limit);
        $names = Support::userNames($rows->pluck('assignee_user_id'));
        $today = $ctx->todayDate();
        $closed = Support::taskClosed();

        $mapped = $rows->map(function ($task) use ($names, $today, $closed) {
            $late = null;

            if ($task->due_date !== null) {
                if ($task->completed_at !== null) {
                    $late = max(0, (int) Support::days($task->due_date, $task->completed_at));
                } elseif (! in_array($task->status, $closed, true)) {
                    $late = max(0, (int) Support::days($task->due_date, $today));
                }
            }

            return [
                'number' => Support::link((string) $task->task_number, '/tasks/'.$task->id),
                'title' => $task->title,
                'project' => $task->project_number ? $task->project_number.' · '.$task->project_name : '—',
                'assignee' => $task->assignee_user_id ? ($names[(int) $task->assignee_user_id] ?? '—') : 'Unassigned',
                'status' => Support::statusLabel('task', $task->status),
                'priority' => Support::humanize($task->priority),
                'due' => Support::date($task->due_date),
                'late' => $late ?? '—',
            ];
        })->all();

        $result->section($title, self::TASK_COLUMNS, $mapped, $description, $truncated);
    }

    /**
     * A ticket list section. The query comes from ReportQueries::tickets() (already access-scoped).
     */
    protected function ticketSection(
        ReportResult $result,
        string $title,
        Builder $query,
        ReportContext $ctx,
        ?string $description = null,
    ): void {
        $rows = $query
            ->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->leftJoin('projects', 'projects.id', '=', 'tickets.project_id')
            ->select([
                'tickets.id', 'tickets.ticket_number', 'tickets.title', 'tickets.status', 'tickets.severity',
                'tickets.priority', 'tickets.reported_on', 'tickets.target_resolution_on', 'tickets.owner_user_id',
                'ticket_types.name as type_name', 'projects.project_number',
            ])
            ->orderBy('tickets.reported_on')
            ->orderBy('tickets.id')
            ->limit($ctx->limit + 1)
            ->get();

        $truncated = $rows->count() > $ctx->limit;
        $rows = $rows->take($ctx->limit);
        $names = Support::userNames($rows->pluck('owner_user_id'));

        $mapped = $rows->map(fn ($t) => [
            'number' => Support::link((string) $t->ticket_number, '/tickets/'.$t->id),
            'title' => $t->title,
            'type' => $t->type_name,
            'project' => $t->project_number ?: '—',
            'owner' => $t->owner_user_id ? ($names[(int) $t->owner_user_id] ?? '—') : 'Unassigned',
            'status' => Support::statusLabel('ticket', $t->status),
            'severity' => Support::humanize($t->severity),
            'reported' => Support::date($t->reported_on),
            'target' => Support::date($t->target_resolution_on),
        ])->all();

        $result->section($title, [
            'number' => 'Ticket', 'title' => 'Title', 'type' => 'Type', 'project' => 'Project', 'owner' => 'Owner',
            'status' => 'Status', 'severity' => 'Severity', 'reported' => 'Reported', 'target' => 'Target',
        ], $mapped, $description, $truncated);
    }
}
