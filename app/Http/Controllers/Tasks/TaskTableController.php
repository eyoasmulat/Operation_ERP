<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\TaskTableFilterRequest;
use App\Models\Project;
use App\Models\ProjectTaskEscalation;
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

        $projectForOps = ! empty($filters['project'])
            ? Project::query()->find((int) $filters['project'])
            : null;
        $canShareWithOps = $projectForOps !== null
            && ! $projectForOps->isArchived()
            && $actor->can('escalateTasks', $projectForOps);

        $activeOpsStatuses = $canShareWithOps
            ? ProjectTaskEscalation::query()
                ->where('project_id', $projectForOps->id)
                ->whereNotNull('task_id')
                ->whereIn('status', [
                    ProjectTaskEscalation::STATUS_SUBMITTED,
                    ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
                    ProjectTaskEscalation::STATUS_RETURNED,
                ])
                ->pluck('status', 'task_id')
                ->all()
            : [];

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
            ->editColumn('title', function (Task $t): string {
                if ($t->parent_task_id !== null) {
                    $depth = 1;
                    $cursor = $t->parentTask;
                    while ($cursor && $cursor->parent_task_id !== null) {
                        $depth++;
                        $cursor = $cursor->parentTask;
                    }

                    $indentClass = match ($depth) {
                        1 => 'ml-3 sm:ml-5 pl-2.5 sm:pl-3 border-l-2 border-primary/30 dark:border-primary/40 py-0.5',
                        2 => 'ml-7 sm:ml-10 pl-2.5 sm:pl-3 border-l-2 border-primary/50 dark:border-primary/60 py-0.5',
                        default => 'ml-10 sm:ml-14 pl-2.5 sm:pl-3 border-l-2 border-primary/70 dark:border-primary/80 py-0.5',
                    };

                    $badgeLabel = $depth >= 2 ? 'Sub-subtask' : 'Subtask';
                    $badgeClass = $depth >= 2
                        ? 'bg-sky-500/10 text-sky-600 dark:text-sky-400 border border-sky-500/20'
                        : 'bg-primary/10 text-primary border border-primary/20';

                    $parentNumber = $t->parentTask ? e($t->parentTask->task_number) : ('#'.e((string) $t->parent_task_id));
                    $parentLink = '<a data-inertia-link href="/tasks/'.e((string) $t->parent_task_id).'" class="font-medium text-muted-foreground hover:text-primary hover:underline">'.$parentNumber.'</a>';

                    $lineage = 'part of '.$parentLink;
                    if ($depth >= 2 && $t->parentTask?->parentTask) {
                        $root = $t->parentTask->parentTask;
                        $rootLink = '<a data-inertia-link href="/tasks/'.e((string) $root->id).'" class="font-medium text-muted-foreground hover:text-primary hover:underline">'.e($root->task_number).'</a>';
                        $lineage = 'part of '.$parentLink.' <span class="text-muted-foreground/40 font-sans">›</span> '.$rootLink;
                    }

                    $subtasksBadge = (int) $t->subtasks_total > 0
                        ? '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-medium bg-muted text-foreground/80 border border-border" title="Subtasks progress"><span class="size-1.5 rounded-full bg-primary"></span><span>'.e("{$t->subtasks_done}/{$t->subtasks_total} subtasks").'</span></span>'
                        : '';

                    return '<div class="min-w-0 '.$indentClass.'">'
                        .'<div class="flex flex-wrap items-center gap-1.5">'
                        .'<span class="inline-flex items-center gap-1 font-mono text-xs text-primary/70 select-none" title="'.e($badgeLabel).'">'
                        .'<span class="text-sm font-bold leading-none">└─</span>'
                        .'<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold uppercase tracking-wider '.$badgeClass.'">'.e($badgeLabel).'</span>'
                        .'</span>'
                        .'<a data-inertia-link href="/tasks/'.e((string) $t->id).'" class="font-semibold text-foreground hover:text-primary hover:underline">'.e($t->title).'</a>'
                        .$subtasksBadge
                        .'</div>'
                        .'<div class="flex flex-wrap items-center gap-1.5 font-mono text-xs text-muted-foreground mt-0.5">'
                        .'<span>'.e($t->task_number).'</span>'
                        .'<span>•</span>'
                        .'<span class="text-muted-foreground/80">'.$lineage.'</span>'
                        .'</div>'
                        .'</div>';
                }

                $subtasksBadge = (int) $t->subtasks_total > 0
                    ? '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-medium bg-muted text-foreground/80 border border-border" title="Subtasks progress"><span class="size-1.5 rounded-full bg-primary"></span><span>'.e("{$t->subtasks_done}/{$t->subtasks_total} subtasks").'</span></span>'
                    : '';

                return '<div class="min-w-0">'
                    .'<div class="flex flex-wrap items-center gap-1.5">'
                    .'<a data-inertia-link href="/tasks/'.e((string) $t->id).'" class="font-semibold text-foreground hover:text-primary hover:underline">'.e($t->title).'</a>'
                    .$subtasksBadge
                    .'</div>'
                    .'<div class="font-mono text-xs text-muted-foreground mt-0.5">'.e($t->task_number).'</div>'
                    .'</div>';
            })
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
            ->addColumn('actions', function (Task $t) use ($actor, $canShareWithOps, $activeOpsStatuses, $projectForOps): string {
                $opsAction = '';
                if ($canShareWithOps) {
                    $opsStatus = $activeOpsStatuses[$t->id] ?? null;
                    if ($opsStatus !== null) {
                        $statusLabel = ProjectTaskEscalation::STATUSES[$opsStatus] ?? 'Monitoring';
                        $title = "Shared with Operations ({$statusLabel}) — View in Ops Monitoring";
                        $opsAction = '<a data-inertia-link href="/projects/'.e((string) $projectForOps->id).'/escalations" aria-label="'.e($title).'" title="'.e($title).'" class="inline-grid size-8 place-items-center rounded-lg border border-blue-200 bg-blue-50 text-blue-600 shadow-xs transition-colors hover:bg-blue-100 dark:border-blue-800 dark:bg-blue-950/50 dark:text-blue-300">'
                            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg>'
                            .'</a>';
                    } else {
                        $opsAction = '<button type="button" data-action="share-with-ops" data-id="'.e((string) $t->id).'" aria-label="Share with Operations" title="Share with Operations Monitoring" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-[#0057C6] shadow-xs transition-colors hover:border-[#0057C6]/40 hover:bg-[#EAF2FD]">'
                            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.536 21.686a.5.5 0 0 0 .937-.024l6.5-19a.496.496 0 0 0-.635-.635l-19 6.5a.5.5 0 0 0-.024.937l7.93 3.18a2 2 0 0 1 1.112 1.11z"/><path d="m21.854 2.147-10.94 10.939"/></svg>'
                            .'</button>';
                    }
                }

                return DataTableHtml::actions([
                    $opsAction,
                    DataTableHtml::eyeLink('/tasks/'.$t->id, 'View task'),
                    ! $t->isClosed() && $actor->can('update', $t) ? DataTableHtml::editLink('/tasks/'.$t->id.'/edit', 'Edit task') : '',
                ]);
            })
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
