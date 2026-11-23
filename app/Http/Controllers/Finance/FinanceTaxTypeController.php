<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceTaxTypeRequest;
use App\Models\FinanceTaxType;
use App\Services\Finance\FinanceConfigurationService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class FinanceTaxTypeController extends Controller
{
    public function __construct(
        private readonly FinanceConfigurationService $finance,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('finance/tax-types/index', [
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $canManage = $request->user()->can('finance_settings.manage');

        $query = FinanceTaxType::query()
            ->withCount('taxRates')
            ->orderBy('code');

        return DataTables::eloquent($query)
            ->editColumn('code', fn (FinanceTaxType $t): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($t->code).'</span>')
            ->editColumn('name', fn (FinanceTaxType $t): string => '<span class="font-semibold text-foreground">'.e($t->name).'</span>'
                .($t->description ? '<div class="text-xs text-muted-foreground">'.e($t->description).'</div>' : ''))
            ->addColumn('rates_count', fn (FinanceTaxType $t): string => '<span class="font-mono text-xs text-muted-foreground">'.(int) $t->tax_rates_count.'</span>')
            ->addColumn('status', fn (FinanceTaxType $t): string => DataTableHtml::badge($t->is_active ? 'Active' : 'Inactive', $t->is_active ? 'green' : 'slate'))
            ->addColumn('actions', function (FinanceTaxType $t) use ($canManage): string {
                if (! $canManage) {
                    return '';
                }

                $payload = json_encode([
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'description' => $t->description ?? '',
                ], JSON_THROW_ON_ERROR);

                $buttons = [
                    DataTableHtml::editAction('edit-tax-type', 'Edit tax type', ['row' => $payload]),
                    $t->is_active
                        ? DataTableHtml::deactivateAction(['id' => $t->id], 'Deactivate tax type')
                        : DataTableHtml::activateAction(['id' => $t->id], 'Activate tax type'),
                ];

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['code', 'name', 'rates_count', 'status', 'actions'])
            ->only(['code', 'name', 'rates_count', 'status', 'actions'])
            ->toJson();
    }

    public function store(FinanceTaxTypeRequest $request): RedirectResponse
    {
        $taxType = $this->finance->createTaxType($request->validated(), $request->user());

        return back()->with('status', "Tax type {$taxType->code} — {$taxType->name} created.");
    }

    public function update(FinanceTaxTypeRequest $request, FinanceTaxType $taxType): RedirectResponse
    {
        $updated = $this->finance->updateTaxType($taxType, $request->validated());

        return back()->with('status', "Tax type {$updated->code} — {$updated->name} updated.");
    }

    public function deactivate(FinanceTaxType $taxType): RedirectResponse
    {
        $this->finance->setTaxTypeActive($taxType, false);

        return back()->with('status', "Tax type {$taxType->code} deactivated.");
    }

    public function activate(FinanceTaxType $taxType): RedirectResponse
    {
        $this->finance->setTaxTypeActive($taxType, true);

        return back()->with('status', "Tax type {$taxType->code} activated.");
    }
}
