<?php

namespace App\Http\Controllers\MonthlyPlans;

use App\Http\Controllers\Controller;
use App\Http\Requests\MonthlyPlans\MonthlyPlanTableFilterRequest;
use App\Models\MonthlyPlan;
use App\Services\MonthlyPlans\MonthlyPlanTableQuery;
use App\Services\StatusTransitions;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class MonthlyPlanTableController extends Controller
{
    public function __construct(private readonly StatusTransitions $statuses) {}

    public function __invoke(MonthlyPlanTableFilterRequest $request, MonthlyPlanTableQuery $tableQuery): JsonResponse
    {
        $actor = $request->user();
        $this->authorize('viewAny', MonthlyPlan::class);

        $filters = $request->filters();
        $labels = $this->statuses->labels('monthly_plan');

        $plans = $tableQuery->baseQuery($actor);
        $plans = $tableQuery->applyFilters($plans, $filters, $actor);

        $model = new MonthlyPlan;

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
            ->editColumn('plan_number', fn (MonthlyPlan $p) => '<div class="min-w-0"><a data-inertia-link href="/monthly-plans/'.e((string) $p->id).'" class="font-semibold text-foreground hover:text-primary">'
                .e($p->title ?: 'Untitled month').'</a><div class="font-mono text-xs text-muted-foreground">'.e($p->plan_number).'</div></div>')
            ->addColumn('period', fn (MonthlyPlan $p) => '<div class="flex items-center gap-2">'
                .($p->period_start === null ? '' : DataTableHtml::dateTile($p->period_start))
                .'<span class="text-muted-foreground" aria-hidden="true">→</span>'
                .($p->period_end === null ? '' : DataTableHtml::dateTile($p->period_end)).'</div>')
            ->addColumn('scope', function (MonthlyPlan $p) {
                $scopeBadge = match ($p->plan_scope) {
                    'employee' => '<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-blue-50 text-blue-700 border border-blue-200">Employee</span>',
                    'project' => '<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Project</span>',
                    default => '<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-purple-50 text-purple-700 border border-purple-200">Unit</span>',
                };

                $scopeDesc = $p->project !== null
                    ? "{$p->project->project_number} · {$p->project->name}"
                    : ($p->organizationalUnit?->name ?? ($p->isEmployeePlan() ? 'Individual Plan' : '—'));

                return '<div class="flex items-center gap-1.5">'.$scopeBadge.'<span class="text-xs text-muted-foreground">'.e($scopeDesc).'</span></div>';
            })
            ->addColumn('owner', fn (MonthlyPlan $p) => $p->owner === null ? '<span class="text-muted-foreground">—</span>' : DataTableHtml::person($p->owner->name))
            ->addColumn('status', function (MonthlyPlan $p) use ($labels) {
                $badge = DataTableHtml::badge($labels[$p->status] ?? $p->status, StatusTones::plan((string) $p->status));

                if ($p->isPastDueForClose()) {
                    $badge .= ' '.DataTableHtml::badge('month ended', 'red');
                }

                return '<span class="inline-flex flex-wrap items-center gap-1.5">'.$badge.'</span>';
            })
            ->editColumn('commitments_count', fn (MonthlyPlan $p) => '<span class="text-muted-foreground">'.(int) $p->commitments_count.((int) $p->commitments_count === 1 ? ' commitment' : ' commitments').'</span>')
            ->addColumn('actions', fn (MonthlyPlan $p) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/monthly-plans/'.$p->id, 'View plan'),
            ]))
            ->filterColumn('plan_number', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(monthly_plans.title) LIKE ?', [$like])->orWhereRaw('LOWER(monthly_plans.plan_number) LIKE ?', [$like]);
            }))
            ->orderColumn('plan_number', 'monthly_plans.plan_number $1')
            ->orderColumn('period', 'monthly_plans.period_start $1')
            ->orderColumn('status', 'monthly_plans.status $1')
            ->orderColumn('commitments_count', 'commitments_count $1')
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->rawColumns(['plan_number', 'period', 'scope', 'owner', 'status', 'commitments_count', 'actions'])
            ->only(['plan_number', 'period', 'scope', 'owner', 'status', 'commitments_count', 'actions'])
            ->toJson();
    }
}
