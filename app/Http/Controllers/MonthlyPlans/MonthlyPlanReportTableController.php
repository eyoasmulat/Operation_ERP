<?php

namespace App\Http\Controllers\MonthlyPlans;

use App\Http\Controllers\Controller;
use App\Http\Requests\MonthlyPlans\MonthlyPlanReportTableFilterRequest;
use App\Models\MonthlyPlanReport;
use App\Services\MonthlyPlans\MonthlyPlanReportTableQuery;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class MonthlyPlanReportTableController extends Controller
{
    public function __invoke(
        MonthlyPlanReportTableFilterRequest $request,
        MonthlyPlanReportTableQuery $tableQuery
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user && $user->can('monthly_plans.view'), 403);

        $filters = $request->filters();
        $query = $tableQuery->baseQuery($user);
        $query = $tableQuery->applyFilters($query, $filters);

        return DataTables::eloquent($query)
            ->filter(function ($q) use ($tableQuery, $request): void {
                $search = $request->input('search.value');
                if (! is_string($search) || $search === '') {
                    $search = is_string($request->input('search')) ? $request->input('search') : '';
                }

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($search !== '' && ! $request->has('columns')) {
                    $tableQuery->applySearch($q, $search);
                }
            }, true)
            ->editColumn('report_number', function (MonthlyPlanReport $r): string {
                return '<a data-inertia-link href="/monthly-plans/reports/'.e((string) $r->id).'" class="font-medium text-primary hover:underline">'
                    .e($r->report_number)
                    .'</a>';
            })
            ->addColumn('period', function (MonthlyPlanReport $r): string {
                $start = $r->period_start?->toDateString() ?: '—';
                $end = $r->period_end?->toDateString() ?: '—';

                return '<span class="text-sm">'.e($start).' <span class="text-muted-foreground">→</span> '.e($end).'</span>';
            })
            ->editColumn('status', function (MonthlyPlanReport $r): string {
                $tone = match ($r->status) {
                    'approved' => 'green',
                    'returned' => 'red',
                    'submitted' => 'blue',
                    default => 'amber',
                };

                return DataTableHtml::badge(ucfirst($r->status), $tone);
            })
            ->addColumn('owner', function (MonthlyPlanReport $r): string {
                return $r->owner ? DataTableHtml::person($r->owner->name) : '<span class="text-muted-foreground">—</span>';
            })
            ->addColumn('reviewer', function (MonthlyPlanReport $r): string {
                return $r->reviewer ? DataTableHtml::person($r->reviewer->name) : '<span class="text-muted-foreground">—</span>';
            })
            ->addColumn('results', function (MonthlyPlanReport $r): string {
                $metrics = $r->metrics_snapshot ?? [];
                $approved = (int) ($metrics['approved'] ?? 0);
                $planned = (int) ($metrics['planned'] ?? 0);
                $missed = (int) ($metrics['missed'] ?? 0);
                $carried = (int) ($metrics['carried'] ?? 0);

                return '<span class="text-xs text-muted-foreground">'
                    ."<strong class=\"text-foreground font-semibold\">{$approved}/{$planned}</strong> approved · {$missed} missed · {$carried} carried"
                    .'</span>';
            })
            ->addColumn('actions', function (MonthlyPlanReport $r): string {
                return '<a data-inertia-link href="/monthly-plans/reports/'.e((string) $r->id).'" class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline">'
                    .'View'
                    .'</a>';
            })
            ->rawColumns(['report_number', 'period', 'status', 'owner', 'reviewer', 'results', 'actions'])
            ->toJson();
    }
}
