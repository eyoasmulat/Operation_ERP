<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\FinanceCostCenter;
use App\Models\FinanceProjectBillingRate;
use App\Models\FinanceTaxRate;
use App\Models\Project;
use App\Services\Finance\FinanceTimeBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FinanceTimeBillingController extends Controller
{
    public function __construct(
        private readonly FinanceTimeBillingService $billing,
    ) {}

    public function index(Request $request): Response
    {
        $projectId = $request->filled('project_id') ? (int) $request->input('project_id') : null;
        $fromDate = $request->filled('from_date') ? (string) $request->input('from_date') : null;
        $toDate = $request->filled('to_date') ? (string) $request->input('to_date') : null;

        $unbilled = $this->billing->unbilledEntries($projectId, $fromDate, $toDate);

        $defaultRates = FinanceProjectBillingRate::query()
            ->whereNull('user_id')
            ->get(['project_id', 'hourly_rate', 'currency'])
            ->keyBy('project_id');

        return Inertia::render('finance/time-billing/index', [
            'unbilled' => $unbilled,
            'filters' => [
                'project_id' => $projectId ? (string) $projectId : '',
                'from_date' => $fromDate ?? '',
                'to_date' => $toDate ?? '',
            ],
            'projects' => Project::query()
                ->orderBy('name')
                ->limit(300)
                ->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p): array => [
                    'id' => $p->id,
                    'label' => $p->project_number ? "{$p->project_number} — {$p->name}" : $p->name,
                    'default_rate' => $defaultRates->has($p->id) ? (float) $defaultRates->get($p->id)->hourly_rate : null,
                ])
                ->all(),
            'customers' => Customer::query()
                ->with(['organization:id,name', 'contact:id,first_name,last_name'])
                ->orderBy('id')
                ->limit(500)
                ->get()
                ->map(fn (Customer $c): array => [
                    'id' => $c->id,
                    'label' => $c->organization?->name ?? $c->contact?->fullName() ?? "Customer #{$c->id}",
                ])
                ->all(),
            'tax_rates' => FinanceTaxRate::query()
                ->active()
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'rate'])
                ->map(fn (FinanceTaxRate $t): array => [
                    'id' => $t->id,
                    'label' => "{$t->code} — {$t->name} (".rtrim(rtrim((string) $t->rate, '0'), '.').'%)',
                ])
                ->all(),
            'cost_centers' => FinanceCostCenter::query()
                ->active()
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceCostCenter $c): array => ['id' => $c->id, 'label' => "{$c->code} — {$c->name}"])
                ->all(),
            'can' => [
                'create_invoice' => $request->user()->can('finance_invoices.create'),
            ],
        ]);
    }

    public function saveRate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')],
            'hourly_rate' => ['required', 'numeric', 'gt:0'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        $this->billing->upsertProjectRate(
            projectId: (int) $data['project_id'],
            userId: null,
            hourlyRate: (float) $data['hourly_rate'],
            currency: (string) ($data['currency'] ?? 'ETB'),
            actor: $request->user(),
        );

        return back()->with('status', 'Project default hourly billing rate saved.');
    }

    public function generate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')],
            'time_entry_ids' => ['required', 'array', 'min:1'],
            'time_entry_ids.*' => ['integer', Rule::exists('time_entries', 'id')],
            'hourly_rate' => ['nullable', 'numeric', 'gt:0'],
            'group_by' => ['nullable', 'string', Rule::in(['developer', 'entry', 'summary'])],
            'tax_rate_id' => ['nullable', 'integer', Rule::exists('finance_tax_rates', 'id')->whereNull('deleted_at')],
            'cost_center_id' => ['nullable', 'integer', Rule::exists('finance_cost_centers', 'id')->whereNull('deleted_at')],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $invoice = $this->billing->generateInvoiceFromTimeEntries($data, $request->user());

        return redirect()
            ->route('finance.invoices.show', $invoice)
            ->with('status', "Draft invoice {$invoice->invoice_number} generated from approved timesheets.");
    }
}
