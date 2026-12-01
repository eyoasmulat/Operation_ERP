<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\FiscalPeriodStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceCostCenterRequest;
use App\Models\FinanceCostCenter;
use App\Models\FinanceCostCenterBudget;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use App\Services\Finance\FinanceConfigurationService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class FinanceCostCenterController extends Controller
{
    public function __construct(
        private readonly FinanceConfigurationService $finance,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('finance/cost-centers/index', [
            'unit_options' => OrganizationalUnit::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (OrganizationalUnit $u): array => ['id' => $u->id, 'label' => $u->name])
                ->all(),
            'project_options' => Project::query()
                ->orderBy('name')
                ->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p): array => [
                    'id' => $p->id,
                    'label' => $p->project_number ? "{$p->project_number} — {$p->name}" : $p->name,
                ])
                ->all(),
            'manager_options' => User::query()
                ->whereNull('deactivated_at')
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name'])
                ->map(fn (User $u): array => ['id' => $u->id, 'label' => $u->name])
                ->all(),
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $canManage = $request->user()->can('finance_settings.manage');

        $today = now()->toDateString();
        $currentYear = FinanceFiscalYear::query()
            ->where('status', FiscalPeriodStatus::Open->value)
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->orderByDesc('starts_on')
            ->first()
            ?? FinanceFiscalYear::query()
                ->where('status', FiscalPeriodStatus::Open->value)
                ->orderByDesc('starts_on')
                ->first();

        $currentPeriod = $currentYear === null
            ? (FinanceFiscalPeriod::query()
                ->where('status', FiscalPeriodStatus::Open->value)
                ->whereDate('starts_on', '<=', $today)
                ->whereDate('ends_on', '>=', $today)
                ->orderByDesc('starts_on')
                ->first()
                ?? FinanceFiscalPeriod::query()
                    ->where('status', FiscalPeriodStatus::Open->value)
                    ->orderByDesc('starts_on')
                    ->first())
            : null;

        $activeBudgetLabel = $currentYear?->name ?? $currentPeriod?->name;

        $periodBudgets = $currentYear !== null
            ? FinanceCostCenterBudget::query()
                ->where('fiscal_year_id', $currentYear->id)
                ->get()
                ->keyBy('cost_center_id')
            : ($currentPeriod !== null
                ? FinanceCostCenterBudget::query()
                    ->where('fiscal_period_id', $currentPeriod->id)
                    ->get()
                    ->keyBy('cost_center_id')
                : collect());

        $query = FinanceCostCenter::query()
            ->with(['organizationalUnit:id,name', 'project:id,project_number,name', 'manager:id,name'])
            ->orderBy('code');

        return DataTables::eloquent($query)
            ->editColumn('code', fn (FinanceCostCenter $c): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($c->code).'</span>')
            ->editColumn('name', fn (FinanceCostCenter $c): string => '<span class="font-semibold text-foreground">'.e($c->name).'</span>')
            ->addColumn('scope_label', function (FinanceCostCenter $c): string {
                $parts = [];
                if ($c->organizationalUnit !== null) {
                    $parts[] = e($c->organizationalUnit->name);
                }
                if ($c->project !== null) {
                    $parts[] = e($c->project->name);
                }

                return $parts !== []
                    ? '<span class="text-xs text-muted-foreground">'.implode(' · ', $parts).'</span>'
                    : '<span class="text-xs text-muted-foreground">—</span>';
            })
            ->addColumn('manager_name', fn (FinanceCostCenter $c): string => $c->manager !== null
                ? '<span class="text-xs text-foreground">'.e($c->manager->name).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('budget', function (FinanceCostCenter $c) use ($activeBudgetLabel, $periodBudgets): string {
                /** @var FinanceCostCenterBudget|null $budget */
                $budget = $periodBudgets->get($c->id);

                if ($budget === null) {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                $amount = number_format((float) $budget->budget_amount, 2).' '.($budget->currency ?: $c->currency);
                $periodLabel = $activeBudgetLabel !== null ? '<span class="block text-[10px] font-normal text-muted-foreground">'.e($activeBudgetLabel).'</span>' : '';

                return '<span class="font-mono text-xs font-semibold">'.e($amount).'</span>'.$periodLabel;
            })
            ->addColumn('status', fn (FinanceCostCenter $c): string => DataTableHtml::badge($c->is_active ? 'Active' : 'Inactive', $c->is_active ? 'green' : 'slate'))
            ->addColumn('actions', function (FinanceCostCenter $c) use ($canManage): string {
                if (! $canManage) {
                    return '';
                }

                $payload = [
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                    'organizational-unit-id' => $c->organizational_unit_id ? (string) $c->organizational_unit_id : '',
                    'project-id' => $c->project_id ? (string) $c->project_id : '',
                    'manager-user-id' => $c->manager_user_id ? (string) $c->manager_user_id : '',
                    'annual-budget' => $c->annual_budget !== null ? (string) $c->annual_budget : '',
                    'currency' => $c->currency,
                    'description' => $c->description ?? '',
                ];

                $buttons = [
                    DataTableHtml::editAction('edit-cost-center', 'Edit cost center', $payload),
                    $c->is_active
                        ? DataTableHtml::archiveAction('deactivate-cost-center', 'Deactivate cost center', ['id' => $c->id, 'name' => $c->name])
                        : DataTableHtml::restoreAction('activate-cost-center', 'Activate cost center', ['id' => $c->id, 'name' => $c->name]),
                ];

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['code', 'name', 'scope_label', 'manager_name', 'budget', 'status', 'actions'])
            ->only(['code', 'name', 'scope_label', 'manager_name', 'budget', 'status', 'actions'])
            ->toJson();
    }

    public function store(FinanceCostCenterRequest $request): RedirectResponse
    {
        $this->finance->createCostCenter($request->validated(), $request->user());

        return back()->with('status', 'Cost center created.');
    }

    public function update(FinanceCostCenterRequest $request, FinanceCostCenter $costCenter): RedirectResponse
    {
        $this->finance->updateCostCenter($costCenter, $request->validated());

        return back()->with('status', 'Cost center updated.');
    }

    public function deactivate(FinanceCostCenter $costCenter): RedirectResponse
    {
        $this->finance->setCostCenterActive($costCenter, false);

        return back()->with('status', 'Cost center deactivated.');
    }

    public function activate(FinanceCostCenter $costCenter): RedirectResponse
    {
        $this->finance->setCostCenterActive($costCenter, true);

        return back()->with('status', 'Cost center activated.');
    }
}
