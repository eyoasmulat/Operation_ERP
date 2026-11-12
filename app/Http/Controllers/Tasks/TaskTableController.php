<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\TaskTableFilterRequest;
use App\Models\Task;
use App\Services\StatusTransitions;
use App\Services\Tasks\TaskProgress;
use App\Services\Tasks\TaskTableQuery;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class TaskTableController extends Controller
{
    public function __construct(
        private readonly TaskProgress $progress,
        private readonly StatusTransitions $statuses,
    ) {}

    public function __invoke(TaskTableFilterRequest $request, TaskTableQuery $tableQuery): JsonResponse
    {
        $actor = $request->user();
        $this->authorize('viewAny', Task::class);

        $filters = $request->filters();
        $labels = $this->statuses->labels('task');

        $tasks = $tableQuery->baseQuery($actor);
        $tasks = $tableQuery->applyFilters($tasks, $filters, $actor);

        $model = new Task;

        return DataTables::eloquent($tasks)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($query, $keyword);
                }
            }, true)
            ->editColumn('title', fn (Task $t) => '<div class="min-w-0"><div class="flex flex-wrap items-center gap-1.5">'
                .($t->parentTask === null ? '' : '<span class="text-muted-foreground" title="Subtask of '.e($t->parentTask->task_number).'">↳</span>')
                .'<a data-inertia-link href="/tasks/'.e((string) $t->id).'" class="font-semibold text-foreground hover:text-primary">'.e($t->title).'</a>'
                .((int) $t->subtasks_total > 0 ? '<span class="text-xs text-muted-foreground">('.e("{$t->subtasks_done}/{$t->subtasks_total} subtasks").')</span>' : '').'</div>'
                .'<div class="font-mono text-xs text-muted-foreground">'.e($t->task_number).'</div></div>')
            ->addColumn('project', fn (Task $t) => $t->project === null
                ? '<span class="text-muted-foreground">No project</span>'
                : '<a data-inertia-link href="/projects/'.e((string) $t->project->id).'" class="text-sm font-medium text-primary hover:underline">'
                    .e($t->project->name).'</a><div class="font-mono text-xs text-muted-foreground">'.e($t->project->project_number).'</div>')
            ->addColumn('assignee', fn (Task $t) => $t->assignee === null ? '<span class="text-muted-foreground">Unassigned</span>' : DataTableHtml::person($t->assignee->name))
            ->addColumn('status', fn (Task $t) => DataTableHtml::badge($labels[$t->status] ?? $t->status, StatusTones::task((string) $t->status)))
            ->addColumn('priority', fn (Task $t) => DataTableHtml::badge(StatusTones::humanize((string) $t->priority), StatusTones::priority((string) $t->priority)))
            ->editColumn('due_date', fn (Task $t) => '<div class="flex flex-wrap items-center gap-2">'
                .($t->due_date === null ? '<span class="text-muted-foreground">—</span>' : DataTableHtml::dateTile($t->due_date))
                .($t->isOverdue() ? DataTableHtml::badge('overdue', 'red') : '')
                .($t->isDueSoon() ? DataTableHtml::badge('due soon', 'amber') : '').'</div>')
            ->addColumn('progress', function (Task $t): string {
                $percent = $this->progress->percent((string) $t->status, (int) $t->checklist_done, (int) $t->checklist_total, (int) $t->subtasks_done, (int) $t->subtasks_total);

                if ($percent === null) {
                    return '<span class="text-muted-foreground">—</span>';
                }

                return '<span class="inline-flex items-center gap-2"><span class="h-1.5 w-20 rounded-full bg-secondary">'
                    .'<span class="block h-1.5 rounded-full bg-primary" style="width: '.(int) $percent.'%"></span></span>'
                    .'<span class="text-xs font-semibold text-muted-foreground">'.(int) $percent.'%</span></span>';
            })
            ->addColumn('actions', fn (Task $t) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/tasks/'.$t->id, 'View task'),
                ! $t->isClosed() && $actor->can('update', $t) ? DataTableHtml::editLink('/tasks/'.$t->id.'/edit', 'Edit task') : '',
            ]))
            ->filterColumn('title', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(tasks.title) LIKE ?', [$like])->orWhereRaw('LOWER(tasks.task_number) LIKE ?', [$like]);
            }))
            ->orderColumn('title', 'tasks.title $1')
            ->orderColumn('project', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->project(), 'name'), $dir))
            ->orderColumn('assignee', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->assignee(), 'name'), $dir))
            ->orderColumn('status', 'tasks.status $1')
            ->orderColumn('priority', 'tasks.priority $1')
            ->orderColumn('due_date', 'tasks.due_date $1')
            ->rawColumns(['title', 'project', 'assignee', 'status', 'priority', 'due_date', 'progress', 'actions'])
            ->only(['task_number', 'title', 'project', 'assignee', 'status', 'priority', 'due_date', 'progress', 'actions'])
            ->toJson();
    }
}
