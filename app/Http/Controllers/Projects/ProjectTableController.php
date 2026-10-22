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
            ->orderByDesc('projects.id');

        $model = new Project;

        return DataTables::eloquent($projects)
            ->editColumn('project_number', fn (Project $p) => '<span class="font-mono text-xs text-slate-600">'.e($p->project_number).'</span>')
            ->editColumn('name', fn (Project $p) => '<span class="inline-flex flex-wrap items-center gap-2 font-medium text-slate-900">'
                .'<a data-inertia-link href="/projects/'.e((string) $p->id).'" class="hover:underline">'.e($p->name).'</a>'
                .($p->visibility === Project::VISIBILITY_RESTRICTED ? DataTableHtml::badge('restricted', 'slate') : '')
                .($p->isOverdue() ? DataTableHtml::badge('overdue', 'red') : '').'</span>')
            ->addColumn('unit', fn (Project $p) => $p->organizationalUnit?->name ?? '—')
            ->addColumn('owner', fn (Project $p) => $p->owner?->name ?? '—')
            ->addColumn('lead', fn (Project $p) => $p->lead?->name ?? '—')
            ->addColumn('status', fn (Project $p) => '<span class="inline-flex flex-wrap items-center gap-2">'
                .DataTableHtml::badge($labels[$p->status] ?? $p->status, StatusTones::project((string) $p->status))
                .($p->isArchived() ? DataTableHtml::badge('archived', 'amber') : '').'</span>')
            ->addColumn('priority', fn (Project $p) => DataTableHtml::badge(StatusTones::humanize((string) $p->priority), StatusTones::priority((string) $p->priority)))
            ->addColumn('progress', function (Project $p): string {
                $percent = $this->progress->for($p)['percent'];

                if ($percent === null) {
                    return '<span class="text-slate-400">—</span>';
                }

                $percent = (int) $percent;

                return '<span class="inline-flex items-center gap-2"><span class="h-1.5 w-20 rounded-full bg-slate-200">'
                    .'<span class="block h-1.5 rounded-full bg-brand-teal" style="width: '.$percent.'%"></span></span>'
                    .'<span class="text-xs text-slate-600">'.$percent.'%</span></span>';
            })
            ->editColumn('planned_end_date', fn (Project $p) => $p->planned_end_date?->toDateString() ?? '—')
            ->addColumn('actions', fn (Project $p) => DataTableHtml::actions([DataTableHtml::link("/projects/{$p->id}", 'View')]))
            ->orderColumn('unit', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->organizationalUnit(), 'name'), $dir))
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->orderColumn('lead', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->lead(), 'name'), $dir))
            ->rawColumns(['project_number', 'name', 'status', 'priority', 'progress', 'actions']) // only these are HTML; the rest is escaped by Yajra
            ->only(['project_number', 'name', 'unit', 'owner', 'lead', 'status', 'priority', 'progress', 'planned_end_date', 'actions'])
            ->toJson();
    }
}
