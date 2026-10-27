<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Services\StatusTransitions;
use App\Services\Tasks\TaskProgress;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class TaskTableController extends Controller
{
    public function __construct(
        private readonly TaskProgress $progress,
        private readonly StatusTransitions $statuses,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $projectId = $request->integer('project') ?: null;
        $mine = $request->boolean('mine');
        $deadline = trim((string) $request->query('deadline', '')); // overdue | soon
        $unitId = $request->integer('unit') ?: null;
        $awaiting = $request->boolean('awaiting'); // submitted tasks waiting for my review
        $open = $request->boolean('open'); // every task that is not closed (dashboard drill-down)
        $reviewStatus = (string) config('tasks.review.status', 'in_review');
        $labels = $this->statuses->labels('task');
        $closed = (array) config('tasks.statuses.closed');
        $today = now()->toDateString();

        $tasks = Task::query()
            ->visibleTo($actor)
            ->with(['project:id,project_number,name', 'parentTask:id,task_number,title', 'assignee:id,name', 'owner:id,name'])
            ->withCount([
                'checklistItems as checklist_total',
                'checklistItems as checklist_done' => fn (Builder $q) => $q->where('is_done', true),
                'subtasks as subtasks_total' => fn (Builder $q) => $q->where('status', '!=', config('tasks.statuses.cancelled')),
                'subtasks as subtasks_done' => fn (Builder $q) => $q->where('status', config('tasks.statuses.completed')),
            ])
            ->when($status !== '', fn (Builder $q) => $q->where('tasks.status', $status))
            ->when($priority !== '', fn (Builder $q) => $q->where('tasks.priority', $priority))
            ->when($projectId !== null, fn (Builder $q) => $q->where('tasks.project_id', $projectId))
            ->when($mine, fn (Builder $q) => $q->where('tasks.assignee_user_id', $actor->id))
            ->when($unitId !== null, fn (Builder $q) => $q->where('tasks.organizational_unit_id', $unitId))
            ->when($awaiting, fn (Builder $q) => $q->whereIn('tasks.status', [$reviewStatus, (string) config('tasks.review.reviewed', 'reviewed')])->where('tasks.reviewer_user_id', $actor->id))
            ->when($deadline === 'overdue', fn (Builder $q) => $q->whereNotIn('tasks.status', $closed)->where('tasks.due_date', '<', $today))
            ->when($deadline === 'soon', fn (Builder $q) => $q->whereNotIn('tasks.status', $closed)
                ->whereBetween('tasks.due_date', [$today, now()->addDays((int) config('tasks.due_soon_days', 3))->toDateString()]))
            // Default order (used until the user clicks a column header): soonest deadline first.
            ->when($open, fn (Builder $q) => $q->whereNotIn('tasks.status', $closed))
            ->orderBy('tasks.due_date')
            ->orderByDesc('tasks.id');

        $model = new Task;

        return DataTables::eloquent($tasks)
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
            ->addColumn('actions', fn (Task $t) => DataTableHtml::actions([DataTableHtml::linkButton("/tasks/{$t->id}", 'Open')]))
            // The first column shows title + number, so search both (case-insensitive on any database).
            ->filterColumn('title', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(tasks.title) LIKE ?', [$like])->orWhereRaw('LOWER(tasks.task_number) LIKE ?', [$like]);
            }))
            ->orderColumn('project', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->project(), 'name'), $dir))
            ->orderColumn('assignee', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->assignee(), 'name'), $dir))
            ->rawColumns(['title', 'project', 'assignee', 'status', 'priority', 'due_date', 'progress', 'actions']) // only these are HTML
            ->only(['task_number', 'title', 'project', 'assignee', 'status', 'priority', 'due_date', 'progress', 'actions'])
            ->toJson();
    }
}