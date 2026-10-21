<?php

namespace App\Http\Controllers\WeeklyPlans;

use App\Http\Controllers\Controller;
use App\Models\WeeklyPlan;
use App\Services\StatusTransitions;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class WeeklyPlanTableController extends Controller
{
    public function __construct(private readonly StatusTransitions $statuses) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        $status = trim((string) $request->query('status', ''));
        $projectId = $request->integer('project') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $mine = $request->boolean('mine');
        $pastDue = $request->boolean('past_due');
        $labels = $this->statuses->labels('weekly_plan');

        $plans = WeeklyPlan::query()
            ->visibleTo($actor)
            ->with(['organizationalUnit:id,name', 'project:id,project_number,name', 'owner:id,name', 'reviewer:id,name'])
            ->withCount('commitments')
            ->when($status !== '', fn (Builder $q) => $q->where('weekly_plans.status', $status))
            ->when($projectId !== null, fn (Builder $q) => $q->where('weekly_plans.project_id', $projectId))
            ->when($unitId !== null, fn (Builder $q) => $q->where('weekly_plans.organizational_unit_id', $unitId))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('weekly_plans.owner_user_id', $actor->id)
                ->orWhere('weekly_plans.reviewer_user_id', $actor->id)))
            ->when($pastDue, fn (Builder $q) => $q->where('weekly_plans.status', 'active')
                ->whereDate('weekly_plans.period_end', '<', now()->toDateString()))
            // Default order (used until the user clicks a column header): latest week first.
            ->orderByDesc('weekly_plans.period_start')
            ->orderByDesc('weekly_plans.id');

        $model = new WeeklyPlan;

        return DataTables::eloquent($plans)
            ->editColumn('plan_number', fn (WeeklyPlan $p) => '<div><span class="font-mono text-xs text-slate-500">'.e($p->plan_number).'</span>'
                .'<span class="mt-0.5 block font-medium text-slate-900">'.e($p->title ?: 'Untitled week').'</span></div>')
            ->addColumn('period', fn (WeeklyPlan $p) => $p->period_start?->toDateString().' → '.$p->period_end?->toDateString())
            ->addColumn('scope', fn (WeeklyPlan $p) => $p->project === null
                ? ($p->organizationalUnit?->name ?? '—')
                : "{$p->project->project_number} · {$p->project->name}")
            ->addColumn('owner', fn (WeeklyPlan $p) => $p->owner?->name ?? '—')
            ->addColumn('status', function (WeeklyPlan $p) use ($labels) {
                $badge = DataTableHtml::badge($labels[$p->status] ?? $p->status, StatusTones::plan((string) $p->status));

                if ($p->isPastDueForClose()) {
                    $badge .= ' '.DataTableHtml::badge('week ended', 'red');
                }

                return $badge;
            })
            ->addColumn('actions', fn (WeeklyPlan $p) => DataTableHtml::actions([DataTableHtml::link("/weekly-plans/{$p->id}", 'View')]))
            // The first column shows number + title, so search both (case-insensitive on any database).
            ->filterColumn('plan_number', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(weekly_plans.title) LIKE ?', [$like])->orWhereRaw('LOWER(weekly_plans.plan_number) LIKE ?', [$like]);
            }))
            ->orderColumn('plan_number', 'weekly_plans.plan_number $1')
            ->orderColumn('period', 'weekly_plans.period_start $1')
            ->orderColumn('status', 'weekly_plans.status $1')
            ->orderColumn('commitments_count', 'commitments_count $1')
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->rawColumns(['plan_number', 'status', 'actions']) // only these are HTML; the rest is escaped by Yajra
            ->only(['plan_number', 'period', 'scope', 'owner', 'status', 'commitments_count', 'actions'])
            ->toJson();
    }
}
