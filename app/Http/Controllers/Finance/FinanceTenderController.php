<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceTaxRate;
use App\Models\Opportunity;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Services\Finance\WonTenderService;
use App\Support\CrmOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FinanceTenderController extends Controller
{
    public function __construct(
        private readonly WonTenderService $tenders,
    ) {}

    public function index(Request $request): Response
    {
        $unitId = $request->integer('organizational_unit_id') ?: null;
        $search = trim((string) $request->query('search', ''));

        $tenders = Opportunity::query()
            ->where('deal_type', 'tender')
            ->with([
                'customer.organization:id,name',
                'customer.contact:id,first_name,last_name',
                'organizationalUnit:id,name,code',
                'project:id,name,project_number',
                'invoices' => fn ($q) => $q->where('status', '!=', InvoiceStatus::Void->value)
                    ->select(['id', 'invoice_number', 'opportunity_id', 'total', 'amount_paid', 'balance_due', 'status']),
            ])
            ->when($unitId !== null, fn ($q) => $q->where('organizational_unit_id', $unitId))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('number', 'like', "%{$search}%")
                        ->orWhere('tender_reference', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('actual_close_date')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(function (Opportunity $opp): array {
                $invoiced = round((float) $opp->invoices->sum('total'), 2);
                $collected = round((float) $opp->invoices->sum('amount_paid'), 2);

                return [
                    'id' => $opp->id,
                    'number' => $opp->number,
                    'name' => $opp->name,
                    'tender_reference' => $opp->tender_reference,
                    'customer_name' => $opp->customer?->displayName() ?? '—',
                    'customer_id' => $opp->customer_id,
                    'team_name' => $opp->organizationalUnit?->name ?? 'Unassigned',
                    'project_name' => $opp->project ? trim(($opp->project->project_number ? $opp->project->project_number.' — ' : '').$opp->project->name) : null,
                    'project_id' => $opp->project_id,
                    'award_date' => $opp->actual_close_date?->toDateString() ?? $opp->won_at?->toDateString(),
                    'currency' => $opp->currency ?: 'ETB',
                    'contract_value' => round((float) $opp->estimated_amount, 2),
                    'invoiced_amount' => $invoiced,
                    'collected_amount' => $collected,
                    'invoices' => $opp->invoices->map(fn ($inv) => [
                        'id' => $inv->id,
                        'invoice_number' => $inv->invoice_number,
                        'status' => $inv->status instanceof \BackedEnum ? $inv->status->value : (string) $inv->status,
                        'total' => round((float) $inv->total, 2),
                        'amount_paid' => round((float) $inv->amount_paid, 2),
                    ])->values()->all(),
                ];
            })
            ->values();

        $summary = [
            'count' => $tenders->count(),
            'total_contract_value' => round((float) $tenders->sum('contract_value'), 2),
            'total_invoiced' => round((float) $tenders->sum('invoiced_amount'), 2),
            'total_collected' => round((float) $tenders->sum('collected_amount'), 2),
        ];

        $units = OrganizationalUnit::query()
            ->operating()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return Inertia::render('finance/tenders/index', [
            'tenders' => $tenders,
            'summary' => $summary,
            'units' => $units,
            'filters' => [
                'organizational_unit_id' => $unitId ? (string) $unitId : '',
                'search' => $search,
            ],
            'can' => [
                'create' => $request->user()->can('finance_tenders.create'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $customers = Customer::query()
            ->with(['organization:id,name', 'contact:id,first_name,last_name'])
            ->latest('id')
            ->limit(250)
            ->get()
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->displayName().' ('.$c->number.')',
            ])
            ->values();

        $units = OrganizationalUnit::query()
            ->operating()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $projects = Project::query()
            ->orderBy('name')
            ->get(['id', 'name', 'project_number'])
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => ($p->project_number ? $p->project_number.' — ' : '').$p->name,
            ])
            ->values();

        $revenueAccounts = FinanceAccount::query()
            ->where('type', 'revenue')
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (FinanceAccount $a) => [
                'id' => $a->id,
                'name' => "{$a->code} — {$a->name}",
            ])
            ->values();

        $taxRates = FinanceTaxRate::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'rate'])
            ->map(fn (FinanceTaxRate $r) => [
                'id' => $r->id,
                'name' => "{$r->name} ({$r->rate}%)",
            ])
            ->values();

        $costCenters = FinanceCostCenter::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn (FinanceCostCenter $cc) => [
                'id' => $cc->id,
                'name' => "{$cc->code} — {$cc->name}",
            ])
            ->values();

        return Inertia::render('finance/tenders/create', [
            'customers' => $customers,
            'units' => $units,
            'projects' => $projects,
            'revenueAccounts' => $revenueAccounts,
            'taxRates' => $taxRates,
            'costCenters' => $costCenters,
            'defaultCurrency' => CrmOptions::defaultCurrency(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'tender_reference' => ['nullable', 'string', 'max:120'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'new_organization_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'organizational_unit_id' => ['required', 'integer', 'exists:organizational_units,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'award_date' => ['required', 'date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'contract_value' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'create_invoice' => ['nullable', 'boolean'],
            'send_invoice' => ['nullable', 'boolean'],
            'invoice_amount' => ['nullable', 'numeric', 'min:0.01'],
            'invoice_description' => ['nullable', 'string', 'max:500'],
            'issue_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'revenue_account_id' => ['nullable', 'integer', 'exists:finance_accounts,id'],
            'tax_rate_id' => ['nullable', 'integer', 'exists:finance_tax_rates,id'],
            'cost_center_id' => ['nullable', 'integer', 'exists:finance_cost_centers,id'],
        ]);

        $result = $this->tenders->register($validated, $request->user());

        if ($result['invoice'] !== null) {
            return redirect()
                ->route('finance.invoices.show', $result['invoice'])
                ->with('success', "Won tender {$result['opportunity']->number} registered and invoice {$result['invoice']->invoice_number} created.");
        }

        return redirect()
            ->route('finance.tenders.index')
            ->with('success', "Won tender {$result['opportunity']->number} registered.");
    }
}
