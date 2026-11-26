<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceFiscalPeriodRequest;
use App\Models\FinanceCostCenter;
use App\Models\FinanceCostCenterBudget;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Services\Finance\FinanceConfigurationService;
use App\Services\Finance\FinanceReportService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class FinanceFiscalPeriodController extends Controller
{
    public function __construct(
        private readonly FinanceConfigurationService $finance,
        private readonly FinanceReportService $reports,
    ) {}

    public function index(Request $request): Response
    {
        $years = FinanceFiscalYear::query()
            ->with(['closedBy:id,name', 'periods.closedBy:id,name'])
            ->withCount('budgets')
            ->orderByDesc('starts_on')
            ->get()
            ->map(fn (FinanceFiscalYear $year): array => [
                'id' => $year->id,
                'name' => $year->name,
                'starts_on' => $year->starts_on->toDateString(),
                'ends_on' => $year->ends_on->toDateString(),
                'status' => $year->status->value,
                'status_label' => $year->status->label(),
                'is_closed' => $year->isClosed(),
                'closed_info' => $year->isClosed()
                    ? ($year->closedBy?->name ?? 'System').($year->closed_at ? ' · '.$year->closed_at->format('Y-m-d') : '')
                    : null,
                'budgets_count' => (int) $year->budgets_count,
                'open_periods_count' => $year->periods->filter(fn (FinanceFiscalPeriod $p) => ! $p->isClosed())->count(),
                'total_periods_count' => $year->periods->count(),
                'periods' => $year->periods->map(fn (FinanceFiscalPeriod $p): array => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'fiscal_year' => $p->fiscal_year,
                    'starts_on' => $p->starts_on->toDateString(),
                    'ends_on' => $p->ends_on->toDateString(),
                    'status' => $p->status->value,
                    'status_label' => $p->status->label(),
                    'is_closed' => $p->isClosed(),
                    'closed_info' => $p->isClosed()
                        ? ($p->closedBy?->name ?? 'System').($p->closed_at ? ' · '.$p->closed_at->format('Y-m-d') : '')
                        : null,
                ])->values()->all(),
            ])
            ->all();

        return Inertia::render('finance/fiscal-periods/index', [
            'fiscal_years' => $years,
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $canManage = $request->user()->can('finance_settings.manage');

        $query = FinanceFiscalPeriod::query()
            ->with('closedBy:id,name')
            ->orderByDesc('starts_on');

        return DataTables::eloquent($query)
            ->editColumn('name', fn (FinanceFiscalPeriod $p): string => '<span class="font-semibold text-foreground">'.e($p->name).'</span>')
            ->addColumn('date_range', fn (FinanceFiscalPeriod $p): string => '<span class="font-mono text-xs text-muted-foreground">'.e($p->starts_on->toDateString().' → '.$p->ends_on->toDateString()).'</span>')
            ->editColumn('status', fn (FinanceFiscalPeriod $p): string => DataTableHtml::badge($p->status->label(), $p->isClosed() ? 'slate' : 'green'))
            ->addColumn('closed_info', fn (FinanceFiscalPeriod $p): string => $p->isClosed()
                ? '<span class="text-xs text-muted-foreground">'.e(($p->closedBy?->name ?? 'System').($p->closed_at ? ' · '.$p->closed_at->format('Y-m-d') : '')).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('actions', function (FinanceFiscalPeriod $p) use ($canManage): string {
                $budgetIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>';

                $buttons = [
                    DataTableHtml::iconAction('manage-budgets', $budgetIcon, 'Period budgets', [
                        'id' => $p->id,
                        'name' => $p->name,
                        'date-range' => $p->starts_on->toDateString().' → '.$p->ends_on->toDateString(),
                        'is-closed' => $p->isClosed() ? '1' : '0',
                    ], 'primary'),
                ];

                if (! $canManage) {
                    return DataTableHtml::actions($buttons);
                }

                if (! $p->isClosed()) {
                    $buttons[] = DataTableHtml::editAction('edit-period', 'Edit fiscal period', [
                        'id' => $p->id,
                        'name' => $p->name,
                        'fiscal-year' => (string) $p->fiscal_year,
                        'starts-on' => $p->starts_on->toDateString(),
                        'ends-on' => $p->ends_on->toDateString(),
                    ]);
                    $buttons[] = DataTableHtml::archiveAction('close-period', 'Close fiscal period', [
                        'id' => $p->id,
                        'name' => $p->name,
                    ]);
                } else {
                    $buttons[] = DataTableHtml::restoreAction('reopen-period', 'Reopen fiscal period', [
                        'id' => $p->id,
                        'name' => $p->name,
                    ]);
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['name', 'date_range', 'status', 'closed_info', 'actions'])
            ->only(['name', 'fiscal_year', 'date_range', 'status', 'closed_info', 'actions'])
            ->toJson();
    }

    public function store(FinanceFiscalPeriodRequest $request): RedirectResponse
    {
        $this->finance->createFiscalPeriod($request->validated(), $request->user());

        return back()->with('status', 'Fiscal period created.');
    }

    public function update(FinanceFiscalPeriodRequest $request, FinanceFiscalPeriod $period): RedirectResponse
    {
        $this->finance->updateFiscalPeriod($period, $request->validated());

        return back()->with('status', 'Fiscal period updated.');
    }

    public function close(Request $request, FinanceFiscalPeriod $period): RedirectResponse
    {
        $this->finance->closeFiscalPeriod($period, $request->user());

        return back()->with('status', 'Fiscal period closed.');
    }

    public function reopen(Request $request, FinanceFiscalPeriod $period): RedirectResponse
    {
        $this->finance->reopenFiscalPeriod($period, $request->user());

        return back()->with('status', 'Fiscal period reopened.');
    }

    public function closeReview(FinanceFiscalPeriod $period): JsonResponse
    {
        $readiness = $this->reports->periodCloseReadiness($period);
        $tax = $this->reports->periodTaxSummary($period);

        return response()->json([
            ...$readiness,
            'tax_snapshot' => [
                'net_vat_payable' => $tax['vat']['net_vat_payable'],
                'wht_payable' => $tax['wht']['wht_payable'],
                'wht_receivable' => $tax['wht']['wht_receivable'],
            ],
        ]);
    }

    public function taxSummary(FinanceFiscalPeriod $period): JsonResponse
    {
        return response()->json($this->reports->periodTaxSummary($period));
    }

    public function budgets(FinanceFiscalPeriod $period): JsonResponse
    {
        $existing = FinanceCostCenterBudget::query()
            ->where('fiscal_period_id', $period->id)
            ->get()
            ->keyBy('cost_center_id');

        $costCenters = FinanceCostCenter::query()
            ->active()
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'currency']);

        $previousPeriod = ! $period->isClosed()
            ? $this->finance->findPreviousPeriodWithBudgets($period)
            : null;

        return response()->json([
            'period' => [
                'id' => $period->id,
                'name' => $period->name,
                'date_range' => $period->starts_on->toDateString().' → '.$period->ends_on->toDateString(),
                'is_closed' => $period->isClosed(),
            ],
            'previous_period_name' => $previousPeriod?->name,
            'rows' => $costCenters->map(function (FinanceCostCenter $cc) use ($existing): array {
                /** @var FinanceCostCenterBudget|null $budget */
                $budget = $existing->get($cc->id);

                return [
                    'cost_center_id' => $cc->id,
                    'code' => $cc->code,
                    'name' => $cc->name,
                    'currency' => $budget?->currency ?? $cc->currency ?? 'ETB',
                    'budget_amount' => $budget !== null ? (float) $budget->budget_amount : null,
                ];
            })->all(),
        ]);
    }

    public function updateBudgets(Request $request, FinanceFiscalPeriod $period): RedirectResponse
    {
        $validated = $request->validate([
            'budgets' => ['required', 'array'],
            'budgets.*.cost_center_id' => ['required', 'integer', 'exists:finance_cost_centers,id'],
            'budgets.*.budget_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
        ]);

        $this->finance->syncPeriodBudgets($period, $validated['budgets'], $request->user());

        return back()->with('status', "Budgets saved for {$period->name}.");
    }

    public function copyPreviousBudgets(Request $request, FinanceFiscalPeriod $period): RedirectResponse
    {
        $count = $this->finance->copyBudgetsFromPreviousPeriod($period, $request->user());

        return back()->with('status', "Copied {$count} cost center budget(s) into {$period->name}.");
    }

    public function storeYear(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'period_structure' => ['required', 'string', 'in:ethiopian_monthly,monthly,quarterly,yearly'],
        ]);

        $year = $this->finance->createFiscalYear($validated, $request->user());

        return back()->with('status', "Fiscal year \"{$year->name}\" created with {$year->periods->count()} period(s).");
    }

    public function closeYear(Request $request, FinanceFiscalYear $year): RedirectResponse
    {
        $this->finance->closeFiscalYear($year, $request->user());

        return back()->with('status', "Fiscal year \"{$year->name}\" closed.");
    }

    public function reopenYear(Request $request, FinanceFiscalYear $year): RedirectResponse
    {
        $this->finance->reopenFiscalYear($year, $request->user());

        return back()->with('status', "Fiscal year \"{$year->name}\" reopened.");
    }

    public function yearBudgets(FinanceFiscalYear $year): JsonResponse
    {
        $existing = FinanceCostCenterBudget::query()
            ->where('fiscal_year_id', $year->id)
            ->get()
            ->keyBy('cost_center_id');

        $costCenters = FinanceCostCenter::query()
            ->active()
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'currency']);

        $previousYear = ! $year->isClosed()
            ? $this->finance->findPreviousYearWithBudgets($year)
            : null;

        return response()->json([
            'year' => [
                'id' => $year->id,
                'name' => $year->name,
                'date_range' => $year->starts_on->toDateString().' → '.$year->ends_on->toDateString(),
                'is_closed' => $year->isClosed(),
            ],
            'previous_year_name' => $previousYear?->name,
            'rows' => $costCenters->map(function (FinanceCostCenter $cc) use ($existing): array {
                /** @var FinanceCostCenterBudget|null $budget */
                $budget = $existing->get($cc->id);

                return [
                    'cost_center_id' => $cc->id,
                    'code' => $cc->code,
                    'name' => $cc->name,
                    'currency' => $budget?->currency ?? $cc->currency ?? 'ETB',
                    'budget_amount' => $budget !== null ? (float) $budget->budget_amount : null,
                ];
            })->all(),
        ]);
    }

    public function updateYearBudgets(Request $request, FinanceFiscalYear $year): RedirectResponse
    {
        $validated = $request->validate([
            'budgets' => ['required', 'array'],
            'budgets.*.cost_center_id' => ['required', 'integer', 'exists:finance_cost_centers,id'],
            'budgets.*.budget_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
        ]);

        $this->finance->syncYearBudgets($year, $validated['budgets'], $request->user());

        return back()->with('status', "Annual budgets saved for {$year->name}.");
    }

    public function copyPreviousYearBudgets(Request $request, FinanceFiscalYear $year): RedirectResponse
    {
        $count = $this->finance->copyBudgetsFromPreviousYear($year, $request->user());

        return back()->with('status', "Copied {$count} cost center budget(s) into {$year->name}.");
    }
}
