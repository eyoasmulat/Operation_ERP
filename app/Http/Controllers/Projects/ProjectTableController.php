<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Projects\ProjectProgress;
use App\Services\StatusTransitions;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class ProjectTableController extends Controller
{
    public function __construct(
        private readonly ProjectProgress $progress,
        private readonly StatusTransitions $statuses,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $unit = $request->integer('unit') ?: null;
        $mine = $request->boolean('mine');
        $open = $request->boolean('open'); // not completed or cancelled (dashboard drill-down)
        $risk = $request->boolean('risk'); // at risk, or open past the planned end date (dashboard drill-down)
        $archived = $request->boolean('archived') && $actor->can('projects.archive');
        $labels = $this->statuses->labels('project');

        $projects = Project::query()
            ->visibleTo($actor)
            ->withProgressCounts()
            ->with(['organizationalUnit:id,name', 'owner:id,name', 'lead:id,name'])
            ->when($archived, fn (Builder $q) => $q->whereNotNull('projects.archived_at'), fn (Builder $q) => $q->whereNull('projects.archived_at'))
            ->when($status !== '', fn (Builder $q) => $q->where('projects.status', $status))
            ->when($priority !== '', fn (Builder $q) => $q->where('projects.priority', $priority))
            ->when($unit !== null, fn (Builder $q) => $q->where('projects.organizational_unit_id', $unit))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('projects.owner_user_id', $actor->id)
                ->orWhere('projects.lead_user_id', $actor->id)
                ->orWhereHas('members', fn (Builder $m) => $m->where('user_id', $actor->id))))
            // Default order (used until the user clicks a column header): newest first.
            ->when($open, fn (Builder $q) => $q->whereNotIn('projects.status', (array) config('projects.statuses.closed')))
            ->when($risk, fn (Builder $q) => app(\App\Services\Dashboard\DashboardQueries::class)->constrainProjectsAtRisk($q))
            ->orderByDesc('projects.id');

        $model = new Project;

        return DataTables::eloquent($projects)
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
            ->addColumn('actions', fn (Project $p) => DataTableHtml::actions([DataTableHtml::linkButton("/projects/{$p->id}", 'Open')]))
            // The first column shows name + number, so search both (case-insensitive on any database).
            ->filterColumn('name', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(projects.name) LIKE ?', [$like])->orWhereRaw('LOWER(projects.project_number) LIKE ?', [$like]);
            }))
            ->orderColumn('unit', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->organizationalUnit(), 'name'), $dir))
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->rawColumns(['name', 'unit', 'owner', 'lead', 'status', 'priority', 'progress', 'planned_end_date', 'actions']) // only these are HTML; the rest is escaped by Yajra
            ->only(['project_number', 'name', 'unit', 'owner', 'lead', 'status', 'priority', 'progress', 'planned_end_date', 'actions'])
            ->toJson();
    }
}