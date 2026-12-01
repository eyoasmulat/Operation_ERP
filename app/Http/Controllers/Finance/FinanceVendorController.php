<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\AccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceVendorRequest;
use App\Models\FinanceAccount;
use App\Models\FinanceVendor;
use App\Services\Finance\FinanceBillService;
use App\Services\Finance\FinanceTableExportService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class FinanceVendorController extends Controller
{
    public function __construct(
        private readonly FinanceBillService $bills,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('finance/vendors/index', [
            'expense_accounts' => FinanceAccount::query()
                ->active()
                ->where('type', AccountType::Expense->value)
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => ['id' => $a->id, 'label' => "{$a->code} — {$a->name}"])
                ->all(),
            'can' => [
                'create' => $request->user()->can('create', FinanceVendor::class),
                'update' => $request->user()->can('finance_payables.update'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $canUpdate = $request->user()->can('finance_payables.update');

        $query = FinanceVendor::query()
            ->with('defaultExpenseAccount:id,code,name')
            ->withCount('bills')
            ->orderBy('name');

        return DataTables::eloquent($query)
            ->editColumn('vendor_number', fn (FinanceVendor $v): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($v->vendor_number).'</span>')
            ->editColumn('name', fn (FinanceVendor $v): string => '<span class="font-semibold text-foreground">'.e($v->name).'</span>'
                .($v->tax_id ? '<div class="font-mono text-[11px] text-muted-foreground">TIN: '.e($v->tax_id).'</div>' : ''))
            ->addColumn('contact_info', function (FinanceVendor $v): string {
                $parts = array_filter([$v->email, $v->phone]);

                return $parts !== []
                    ? '<span class="text-xs text-muted-foreground">'.e(implode(' · ', $parts)).'</span>'
                    : '<span class="text-xs text-muted-foreground">—</span>';
            })
            ->addColumn('default_account_label', fn (FinanceVendor $v): string => $v->defaultExpenseAccount !== null
                ? '<span class="font-mono text-xs text-muted-foreground">'.e("{$v->defaultExpenseAccount->code} — {$v->defaultExpenseAccount->name}").'</span>'
                : '<span class="text-xs text-muted-foreground">5000 — Default</span>')
            ->addColumn('terms', fn (FinanceVendor $v): string => '<span class="font-mono text-xs text-muted-foreground">Net '.$v->payment_terms_days.'d</span>')
            ->addColumn('status', fn (FinanceVendor $v): string => DataTableHtml::badge($v->is_active ? 'Active' : 'Inactive', $v->is_active ? 'green' : 'slate'))
            ->addColumn('actions', function (FinanceVendor $v) use ($canUpdate): string {
                if (! $canUpdate) {
                    return '';
                }

                $payload = json_encode([
                    'id' => $v->id,
                    'name' => $v->name,
                    'tax_id' => $v->tax_id ?? '',
                    'email' => $v->email ?? '',
                    'phone' => $v->phone ?? '',
                    'address' => $v->address ?? '',
                    'default_expense_account_id' => $v->default_expense_account_id,
                    'payment_terms_days' => $v->payment_terms_days,
                    'currency' => $v->currency,
                    'notes' => $v->notes ?? '',
                ], JSON_THROW_ON_ERROR);

                $buttons = [
                    DataTableHtml::editAction('edit-vendor', 'Edit vendor', ['row' => $payload]),
                    $v->is_active
                        ? DataTableHtml::deactivateAction(['id' => $v->id], 'Deactivate vendor')
                        : DataTableHtml::activateAction(['id' => $v->id], 'Activate vendor'),
                ];

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['vendor_number', 'name', 'contact_info', 'default_account_label', 'terms', 'status', 'actions'])
            ->only(['vendor_number', 'name', 'contact_info', 'default_account_label', 'terms', 'status', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $query = FinanceVendor::query()
            ->with('defaultExpenseAccount:id,code,name')
            ->orderBy('name');

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'finance-vendors',
            sheetTitle: 'Vendors',
            headers: ['Vendor #', 'Name', 'TIN / Tax ID', 'Email', 'Phone', 'Default Account', 'Payment Terms (Days)', 'Currency', 'Status'],
            rowMapper: function ($model): array {
                /** @var FinanceVendor $v */
                $v = $model;

                return [
                    $v->vendor_number,
                    $v->name,
                    $v->tax_id ?? '',
                    $v->email ?? '',
                    $v->phone ?? '',
                    $v->defaultExpenseAccount !== null
                        ? "{$v->defaultExpenseAccount->code} — {$v->defaultExpenseAccount->name}"
                        : '5000 — Default',
                    $v->payment_terms_days,
                    $v->currency,
                    $v->is_active ? 'Active' : 'Inactive',
                ];
            },
        );
    }

    public function store(FinanceVendorRequest $request): RedirectResponse
    {
        $vendor = $this->bills->createVendor($request->validated(), $request->user());

        return back()->with('status', "Vendor {$vendor->vendor_number} — {$vendor->name} created.");
    }

    public function update(FinanceVendorRequest $request, FinanceVendor $vendor): RedirectResponse
    {
        $updated = $this->bills->updateVendor($vendor, $request->validated());

        return back()->with('status', "Vendor {$updated->vendor_number} — {$updated->name} updated.");
    }

    public function deactivate(FinanceVendor $vendor): RedirectResponse
    {
        $this->bills->setVendorActive($vendor, false);

        return back()->with('status', "Vendor {$vendor->name} deactivated.");
    }

    public function activate(FinanceVendor $vendor): RedirectResponse
    {
        $this->bills->setVendorActive($vendor, true);

        return back()->with('status', "Vendor {$vendor->name} activated.");
    }
}
