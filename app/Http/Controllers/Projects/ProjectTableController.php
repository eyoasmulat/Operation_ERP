<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectTableFilterRequest;
use App\Models\Project;
use App\Services\Projects\ProjectProgress;
use App\Services\Projects\ProjectTableQuery;
use App\Services\StatusTransitions;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class ProjectTableController extends Controller
{
    public function __construct(
        private readonly ProjectProgress $progress,
        private readonly StatusTransitions $statuses,
    ) {}

    public function __invoke(ProjectTableFilterRequest $request, ProjectTableQuery $tableQuery): JsonResponse
    {
        $actor = $request->user();
        $this->authorize('viewAny', Project::class);

        $filters = $request->filters();
        $labels = $this->statuses->labels('project');

        $projects = $tableQuery->baseQuery($actor);
        $projects = $tableQuery->applyFilters($projects, $filters, $actor);

        $model = new Project;

        return DataTables::eloquent($projects)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($query, $keyword);
                }
            }, true)
            ->editColumn('name', fn (Project $p) => '<div class="min-w-0"><div class="flex flex-wrap items-center gap-2">'
                .'<a data-inertia-link href="/projects/'.e((string) $p->id).'" class="font-semibold text-foreground hover:text-primary">'.e($p->name).'</a>'
                .($p->visibility === Project::VISIBILITY_RESTRICTED ? DataTableHtml::badge('restricted', 'slate') : '')
                .($p->isOverdue() ? DataTableHtml::badge('overdue', 'red') : '').'</div>'
                .'<div class="font-mono text-xs text-muted-foreground">'.e($p->project_number).'</div></div>')
            ->addColumn('unit', fn (Project $p) => '<span class="text-muted-foreground">'.e($p->organizationalUnit?->name ?? '—').'</span>')
            ->addColumn('owner', fn (Project $p) => $p->owner === null ? '<span class="text-muted-foreground">—</span>' : DataTableHtml::person($p->owner->name))
            ->addColumn('lead', fn (Project $p) => $p->lead === null ? '<span class="text-muted-foreground">—</span>' : DataTableHtml::person($p->lead->name))
            ->addColumn('status', fn (Project $p) => '<span class="inline-flex flex-wrap items-center gap-2">'
                .DataTableHtml::badge($labels[$p->status] ?? $p->status, StatusTones::project((string) $p->status))
                .($p->isArchived() ? DataTableHtml::badge('archived', 'amber') : '').'</span>')
            ->addColumn('priority', fn (Project $p) => DataTableHtml::badge(StatusTones::humanize((string) $p->priority), StatusTones::priority((string) $p->priority)))
            ->addColumn('progress', function (Project $p): string {
                $percent = $this->progress->for($p)['percent'];

                if ($percent === null) {
                    return '<span class="text-muted-foreground">—</span>';
                }

                $percent = (int) $percent;

                return '<span class="inline-flex items-center gap-2"><span class="h-1.5 w-24 rounded-full bg-secondary">'
                    .'<span class="block h-1.5 rounded-full bg-primary" style="width: '.$percent.'%"></span></span>'
                    .'<span class="text-xs font-semibold text-muted-foreground">'.$percent.'%</span></span>';
            })
            ->editColumn('planned_end_date', fn (Project $p) => $p->planned_end_date === null
                ? '<span class="text-muted-foreground">—</span>'
                : DataTableHtml::dateTile($p->planned_end_date))
            ->addColumn('actions', fn (Project $p) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/projects/'.$p->id, 'View project'),
                DataTableHtml::editLink('/projects/'.$p->id.'/edit', 'Edit project'),
            ]))
            ->filterColumn('name', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(projects.name) LIKE ?', [$like])->orWhereRaw('LOWER(projects.project_number) LIKE ?', [$like]);
            }))
            ->orderColumn('name', 'projects.name $1')
            ->orderColumn('unit', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->organizationalUnit(), 'name'), $dir))
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->orderColumn('status', 'projects.status $1')
            ->orderColumn('priority', 'projects.priority $1')
            ->orderColumn('planned_end_date', 'projects.planned_end_date $1')
            ->rawColumns(['name', 'unit', 'owner', 'lead', 'status', 'priority', 'progress', 'planned_end_date', 'actions'])
            ->only(['project_number', 'name', 'unit', 'owner', 'lead', 'status', 'priority', 'progress', 'planned_end_date', 'actions'])
            ->toJson();
    }
}
