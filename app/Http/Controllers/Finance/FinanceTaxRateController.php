<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceTaxRateRequest;
use App\Models\FinanceAccount;
use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
use App\Services\Finance\FinanceConfigurationService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class FinanceTaxRateController extends Controller
{
    public function __construct(
        private readonly FinanceConfigurationService $finance,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('finance/tax-rates/index', [
            'tax_types' => FinanceTaxType::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceTaxType $t): array => [
                    'id' => $t->id,
                    'label' => "{$t->name} ({$t->code})",
                ])
                ->all(),
            'account_options' => FinanceAccount::query()
                ->active()
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => [
                    'id' => $a->id,
                    'label' => "{$a->code} — {$a->name}",
                ])
                ->all(),
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $canManage = $request->user()->can('finance_settings.manage');

        $query = FinanceTaxRate::query()
            ->with(['taxAccount:id,code,name', 'taxType:id,code,name'])
            ->orderBy('code');

        return DataTables::eloquent($query)
            ->editColumn('code', fn (FinanceTaxRate $t): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($t->code).'</span>')
            ->editColumn('name', fn (FinanceTaxRate $t): string => '<span class="font-semibold text-foreground">'.e($t->name).'</span>'
                .($t->is_default ? ' <span class="ml-1.5 inline-flex rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-semibold text-blue-700">Default</span>' : ''))
            ->editColumn('type', fn (FinanceTaxRate $t): string => DataTableHtml::badge($t->typeLabel(), 'blue'))
            ->editColumn('rate', fn (FinanceTaxRate $t): string => '<span class="font-mono text-xs font-semibold">'.e(rtrim(rtrim((string) $t->rate, '0'), '.')).'%</span>')
            ->addColumn('account_name', fn (FinanceTaxRate $t): string => $t->taxAccount !== null
                ? '<span class="text-xs text-muted-foreground">'.e("{$t->taxAccount->code} — {$t->taxAccount->name}").'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('status', fn (FinanceTaxRate $t): string => DataTableHtml::badge($t->is_active ? 'Active' : 'Inactive', $t->is_active ? 'green' : 'slate'))
            ->addColumn('actions', function (FinanceTaxRate $t) use ($canManage): string {
                if (! $canManage) {
                    return '';
                }

                $payload = [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'rate' => rtrim(rtrim((string) $t->rate, '0'), '.'),
                    'tax-type-id' => $t->tax_type_id ? (string) $t->tax_type_id : '',
                    'is-inclusive' => $t->is_inclusive ? '1' : '0',
                    'is-default' => $t->is_default ? '1' : '0',
                    'tax-account-id' => $t->tax_account_id ? (string) $t->tax_account_id : '',
                    'description' => $t->description ?? '',
                ];

                $buttons = [
                    DataTableHtml::editAction('edit-tax-rate', 'Edit tax rate', $payload),
                    $t->is_active
                        ? DataTableHtml::archiveAction('deactivate-tax-rate', 'Deactivate tax rate', ['id' => $t->id, 'name' => $t->name])
                        : DataTableHtml::restoreAction('activate-tax-rate', 'Activate tax rate', ['id' => $t->id, 'name' => $t->name]),
                ];

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['code', 'name', 'type', 'rate', 'account_name', 'status', 'actions'])
            ->only(['code', 'name', 'type', 'rate', 'account_name', 'status', 'actions'])
            ->toJson();
    }

    public function store(FinanceTaxRateRequest $request): RedirectResponse
    {
        $this->finance->createTaxRate($request->validated(), $request->user());

        return back()->with('status', 'Tax rate created.');
    }

    public function update(FinanceTaxRateRequest $request, FinanceTaxRate $taxRate): RedirectResponse
    {
        $this->finance->updateTaxRate($taxRate, $request->validated());

        return back()->with('status', 'Tax rate updated.');
    }

    public function deactivate(FinanceTaxRate $taxRate): RedirectResponse
    {
        $this->finance->setTaxRateActive($taxRate, false);

        return back()->with('status', 'Tax rate deactivated.');
    }

    public function activate(FinanceTaxRate $taxRate): RedirectResponse
    {
        $this->finance->setTaxRateActive($taxRate, true);

        return back()->with('status', 'Tax rate activated.');
    }
}
