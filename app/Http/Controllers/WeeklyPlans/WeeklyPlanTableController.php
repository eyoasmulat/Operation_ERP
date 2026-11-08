<?php

namespace App\Http\Controllers\WeeklyPlans;

use App\Http\Controllers\Controller;
use App\Http\Requests\WeeklyPlans\WeeklyPlanTableFilterRequest;
use App\Models\WeeklyPlan;
use App\Services\StatusTransitions;
use App\Services\WeeklyPlans\WeeklyPlanTableQuery;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class WeeklyPlanTableController extends Controller
{
    public function __construct(private readonly StatusTransitions $statuses) {}

    public function __invoke(WeeklyPlanTableFilterRequest $request, WeeklyPlanTableQuery $tableQuery): JsonResponse
    {
        $actor = $request->user();
        $this->authorize('viewAny', WeeklyPlan::class);

        $filters = $request->filters();
        $labels = $this->statuses->labels('weekly_plan');

        $plans = $tableQuery->baseQuery($actor);
        $plans = $tableQuery->applyFilters($plans, $filters, $actor);

        $model = new WeeklyPlan;

        return DataTables::eloquent($plans)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($query, $keyword);
                }
            }, true)
            ->editColumn('plan_number', fn (WeeklyPlan $p) => '<div class="min-w-0"><a data-inertia-link href="/weekly-plans/'.e((string) $p->id).'" class="font-semibold text-foreground hover:text-primary">'
                .e($p->title ?: 'Untitled week').'</a><div class="font-mono text-xs text-muted-foreground">'.e($p->plan_number).'</div></div>')
            ->addColumn('period', fn (WeeklyPlan $p) => '<div class="flex items-center gap-2">'
                .($p->period_start === null ? '' : DataTableHtml::dateTile($p->period_start))
                .'<span class="text-muted-foreground" aria-hidden="true">→</span>'
                .($p->period_end === null ? '' : DataTableHtml::dateTile($p->period_end)).'</div>')
            ->addColumn('scope', fn (WeeklyPlan $p) => '<span class="text-muted-foreground">'.e($p->project === null
                ? ($p->organizationalUnit?->name ?? '—')
                : "{$p->project->project_number} · {$p->project->name}").'</span>')
            ->addColumn('owner', fn (WeeklyPlan $p) => $p->owner === null ? '<span class="text-muted-foreground">—</span>' : DataTableHtml::person($p->owner->name))
            ->addColumn('status', function (WeeklyPlan $p) use ($labels) {
                $badge = DataTableHtml::badge($labels[$p->status] ?? $p->status, StatusTones::plan((string) $p->status));

                if ($p->isPastDueForClose()) {
                    $badge .= ' '.DataTableHtml::badge('week ended', 'red');
                }

                return '<span class="inline-flex flex-wrap items-center gap-1.5">'.$badge.'</span>';
            })
            ->editColumn('commitments_count', fn (WeeklyPlan $p) => '<span class="text-muted-foreground">'.(int) $p->commitments_count.((int) $p->commitments_count === 1 ? ' commitment' : ' commitments').'</span>')
            ->addColumn('actions', fn (WeeklyPlan $p) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/weekly-plans/'.$p->id, 'View plan'),
            ]))
            ->filterColumn('plan_number', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(weekly_plans.title) LIKE ?', [$like])->orWhereRaw('LOWER(weekly_plans.plan_number) LIKE ?', [$like]);
            }))
            ->orderColumn('plan_number', 'weekly_plans.plan_number $1')
            ->orderColumn('period', 'weekly_plans.period_start $1')
            ->orderColumn('status', 'weekly_plans.status $1')
            ->orderColumn('commitments_count', 'commitments_count $1')
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->rawColumns(['plan_number', 'period', 'scope', 'owner', 'status', 'commitments_count', 'actions'])
            ->only(['plan_number', 'period', 'scope', 'owner', 'status', 'commitments_count', 'actions'])
            ->toJson();
    }
}
