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
            ->orderBy('tasks.due_date')
            ->orderByDesc('tasks.id');

        $model = new Task;

        return DataTables::eloquent($tasks)
            ->editColumn('task_number', fn (Task $t) => '<span class="font-mono text-xs text-slate-600">'.e($t->task_number).'</span>')
            ->editColumn('title', fn (Task $t) => ($t->parentTask === null ? '' : '<span class="text-slate-400" title="Subtask of '.e($t->parentTask->task_number).'">↳ </span>')
                .'<a data-inertia-link href="/tasks/'.e((string) $t->id).'" class="font-medium text-slate-900 hover:underline">'.e($t->title).'</a>'
                .((int) $t->subtasks_total > 0 ? ' <span class="text-xs text-slate-500">('.e("{$t->subtasks_done}/{$t->subtasks_total} subtasks").')</span>' : ''))
            ->addColumn('project', fn (Task $t) => $t->project === null
                ? '<span class="text-slate-400">No project</span>'
                : '<a data-inertia-link href="/projects/'.e((string) $t->project->id).'" class="text-brand-teal hover:underline">'
                    .e("{$t->project->project_number} · {$t->project->name}").'</a>')
            ->addColumn('assignee', fn (Task $t) => $t->assignee?->name ?? 'Unassigned')
            ->addColumn('status', fn (Task $t) => DataTableHtml::badge($labels[$t->status] ?? $t->status, StatusTones::task((string) $t->status)))
            ->addColumn('priority', fn (Task $t) => DataTableHtml::badge(StatusTones::humanize((string) $t->priority), StatusTones::priority((string) $t->priority)))
            ->editColumn('due_date', fn (Task $t) => '<span class="inline-flex flex-wrap items-center gap-2">'.e($t->due_date?->toDateString() ?? '—')
                .($t->isOverdue() ? DataTableHtml::badge('overdue', 'red') : '')
                .($t->isDueSoon() ? DataTableHtml::badge('due soon', 'amber') : '').'</span>')
            ->addColumn('progress', function (Task $t): string {
                $percent = $this->progress->percent((string) $t->status, (int) $t->checklist_done, (int) $t->checklist_total, (int) $t->subtasks_done, (int) $t->subtasks_total);

                return $percent === null ? '<span class="text-slate-400">—</span>' : e("{$percent}%");
            })
            ->addColumn('actions', fn (Task $t) => DataTableHtml::actions([DataTableHtml::link("/tasks/{$t->id}", 'View')]))
            ->orderColumn('project', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->project(), 'name'), $dir))
            ->orderColumn('assignee', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->assignee(), 'name'), $dir))
            ->rawColumns(['task_number', 'title', 'project', 'status', 'priority', 'due_date', 'progress', 'actions']) // only these are HTML
            ->only(['task_number', 'title', 'project', 'assignee', 'status', 'priority', 'due_date', 'progress', 'actions'])
            ->toJson();
    }
}
