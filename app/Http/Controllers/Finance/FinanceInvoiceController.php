<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\InvoiceStatus;
use App\Enums\Finance\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceCreditNoteRequest;
use App\Http\Requests\Finance\FinanceInvoiceRequest;
use App\Http\Requests\Finance\FinancePaymentRequest;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalEntry;
use App\Models\FinanceTaxRate;
use App\Models\Opportunity;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\Project;
use App\Services\Finance\FinanceInvoiceService;
use App\Services\Finance\FinanceRecurringBillingService;
use App\Services\Finance\FinanceTableExportService;
use App\Support\DataTableHtml;
use App\Support\EthiopianCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class FinanceInvoiceController extends Controller
{
    public function __construct(
        private readonly FinanceInvoiceService $invoices,
        private readonly FinanceRecurringBillingService $recurringBilling,
    ) {}

    public function index(Request $request): Response
    {
        $summary = [
            'total_invoiced' => (float) FinanceInvoice::query()->where('status', '!=', InvoiceStatus::Void->value)->sum('total'),
            'total_collected' => (float) FinanceInvoice::query()->where('status', '!=', InvoiceStatus::Void->value)->sum('amount_paid'),
            'total_outstanding' => (float) FinanceInvoice::query()
                ->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::PartiallyPaid->value, InvoiceStatus::Overdue->value])
                ->sum('balance_due'),
            'overdue_count' => FinanceInvoice::query()
                ->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::PartiallyPaid->value])
                ->whereDate('due_date', '<', today())
                ->where('balance_due', '>', 0)
                ->count(),
        ];

        return Inertia::render('finance/invoices/index', [
            'summary' => $summary,
            'due_recurring_count' => $this->recurringBilling->dueCount(),
            'status_options' => array_map(
                fn (InvoiceStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                InvoiceStatus::cases(),
            ),
            'can' => [
                'create' => $request->user()->can('create', FinanceInvoice::class),
            ],
        ]);
    }

    public function generateRecurring(Request $request): RedirectResponse
    {
        $result = $this->recurringBilling->generateDueInvoices($request->user());

        if ($result['created'] === 0) {
            return back()->with('status', 'No recurring contracted services are due for billing right now.');
        }

        return back()->with('status', "Generated {$result['created']} draft recurring invoice(s) from CRM contracted services.");
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $request->user();
        $statusFilter = trim((string) $request->query('status', ''));
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = FinanceInvoice::query()
            ->with(['customer.organization:id,name', 'customer.contact:id,first_name,last_name', 'project:id,name'])
            ->when($statusFilter !== '', function ($q) use ($statusFilter): void {
                if ($statusFilter === InvoiceStatus::Overdue->value) {
                    $q->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::PartiallyPaid->value])
                        ->whereDate('due_date', '<', today())
                        ->where('balance_due', '>', 0);
                } else {
                    $q->where('status', $statusFilter);
                }
            })
            ->orderByDesc('issue_date')
            ->orderByDesc('id');

        return DataTables::eloquent($query)
            ->editColumn('invoice_number', fn (FinanceInvoice $inv): string => '<a data-inertia-link href="/finance/invoices/'.$inv->id.'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($inv->invoice_number).'</a>')
            ->addColumn('customer_name', fn (FinanceInvoice $inv): string => '<span class="font-medium text-foreground">'.e($this->customerLabel($inv->customer)).'</span>')
            ->editColumn('issue_date', fn (FinanceInvoice $inv): string => '<span class="font-mono text-xs text-muted-foreground">'.e(EthiopianCalendar::formatForMode($inv->issue_date, $calendarMode)).'</span>')
            ->editColumn('due_date', fn (FinanceInvoice $inv): string => '<span class="font-mono text-xs text-muted-foreground">'.e(EthiopianCalendar::formatForMode($inv->due_date, $calendarMode)).'</span>')
            ->editColumn('total', fn (FinanceInvoice $inv): string => '<span class="font-mono text-xs font-semibold">'.e(number_format((float) $inv->total, 2).' '.$inv->currency).'</span>')
            ->editColumn('balance_due', fn (FinanceInvoice $inv): string => '<span class="font-mono text-xs font-semibold '.((float) $inv->balance_due > 0 ? 'text-amber-700' : 'text-emerald-700').'">'.e(number_format((float) $inv->balance_due, 2).' '.$inv->currency).'</span>')
            ->addColumn('status_badge', function (FinanceInvoice $inv): string {
                $effective = $inv->effectiveStatus();

                return DataTableHtml::badge($effective->label(), $effective->tone());
            })
            ->addColumn('actions', function (FinanceInvoice $inv) use ($actor): string {
                $buttons = [
                    DataTableHtml::eyeLink("/finance/invoices/{$inv->id}", 'View invoice'),
                ];

                if ($actor->can('update', $inv)) {
                    $buttons[] = DataTableHtml::editLink("/finance/invoices/{$inv->id}/edit", 'Edit draft invoice');
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['invoice_number', 'customer_name', 'issue_date', 'due_date', 'total', 'balance_due', 'status_badge', 'actions'])
            ->only(['invoice_number', 'customer_name', 'issue_date', 'due_date', 'total', 'balance_due', 'status_badge', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = FinanceInvoice::query()
            ->with(['customer.organization:id,name', 'customer.contact:id,first_name,last_name'])
            ->when($statusFilter !== '' && $statusFilter !== 'all', function ($q) use ($statusFilter): void {
                if ($statusFilter === InvoiceStatus::Overdue->value) {
                    $q->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::PartiallyPaid->value, InvoiceStatus::Overdue->value])
                        ->whereDate('due_date', '<', now()->toDateString());
                } else {
                    $q->where('status', $statusFilter);
                }
            })
            ->orderByDesc('issue_date')
            ->orderByDesc('id');

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'customer-invoices',
            sheetTitle: 'Customer Invoices',
            headers: ['Invoice #', 'Customer', 'Issue Date', 'Due Date', 'Subtotal', 'Tax', 'Total', 'Balance Due', 'Currency', 'Status'],
            rowMapper: function ($model) use ($calendarMode): array {
                /** @var FinanceInvoice $inv */
                $inv = $model;

                return [
                    $inv->invoice_number,
                    $this->customerLabel($inv->customer),
                    EthiopianCalendar::formatForMode($inv->issue_date, $calendarMode),
                    EthiopianCalendar::formatForMode($inv->due_date, $calendarMode),
                    number_format((float) $inv->subtotal, 2, '.', ''),
                    number_format((float) $inv->tax_total, 2, '.', ''),
                    number_format((float) $inv->total, 2, '.', ''),
                    number_format((float) $inv->balance_due, 2, '.', ''),
                    $inv->currency,
                    $inv->effectiveStatus()->label(),
                ];
            },
        );
    }

    public function create(Request $request): Response
    {
        return Inertia::render('finance/invoices/form', [
            'invoice' => null,
            'initial_opportunity_id' => $request->integer('opportunity_id') ?: null,
            ...$this->formOptions(),
        ]);
    }

    public function store(FinanceInvoiceRequest $request): RedirectResponse
    {
        $invoice = $this->invoices->createDraft($request->validated(), $request->user());

        return redirect()
            ->route('finance.invoices.show', $invoice)
            ->with('status', "Draft invoice {$invoice->invoice_number} created.");
    }

    public function show(Request $request, FinanceInvoice $invoice): Response
    {
        $actor = $request->user();
        $invoice->load([
            'customer.organization:id,name',
            'customer.contact:id,first_name,last_name',
            'opportunity:id,number,name',
            'project:id,project_number,name',
            'costCenter:id,code,name',
            'items.product:id,sku,name',
            'items.taxRate:id,code,name,rate',
            'items.account:id,code,name',
            'payments.depositAccount:id,code,name',
            'payments.recordedBy:id,name',
            'creditNotes.creator:id,name',
            'creator:id,name',
        ]);

        $journalEntries = FinanceJournalEntry::query()
            ->where(function ($q) use ($invoice): void {
                $q->where(function ($sub) use ($invoice): void {
                    $sub->whereIn('reference_type', ['invoice', 'payment', 'invoice_void', 'credit_note'])
                        ->where('reference_id', $invoice->id);
                })->when($invoice->journal_entry_id, fn ($sub) => $sub->orWhere('id', $invoice->journal_entry_id));
            })
            ->with('lines.account:id,code,name')
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (FinanceJournalEntry $j): array => [
                'id' => $j->id,
                'entry_number' => $j->entry_number,
                'entry_date' => $j->entry_date->toDateString(),
                'description' => $j->description,
                'total_debit' => (float) $j->total_debit,
                'total_credit' => (float) $j->total_credit,
                'lines' => $j->lines->map(fn ($l): array => [
                    'id' => $l->id,
                    'account' => $l->account ? "{$l->account->code} — {$l->account->name}" : '—',
                    'description' => $l->description,
                    'debit' => (float) $l->debit,
                    'credit' => (float) $l->credit,
                ])->all(),
            ])
            ->all();

        $effective = $invoice->effectiveStatus();

        return Inertia::render('finance/invoices/show', [
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'customer_name' => $this->customerLabel($invoice->customer),
                'opportunity_label' => $invoice->opportunity ? "{$invoice->opportunity->number} — {$invoice->opportunity->name}" : null,
                'project_label' => $invoice->project ? ($invoice->project->project_number ? "{$invoice->project->project_number} — {$invoice->project->name}" : $invoice->project->name) : null,
                'cost_center_label' => $invoice->costCenter ? "{$invoice->costCenter->code} — {$invoice->costCenter->name}" : null,
                'issue_date' => $invoice->issue_date->toDateString(),
                'due_date' => $invoice->due_date->toDateString(),
                'status' => $effective->value,
                'status_label' => $effective->label(),
                'currency' => $invoice->currency,
                'subtotal' => (float) $invoice->subtotal,
                'tax_total' => (float) $invoice->tax_total,
                'total' => (float) $invoice->total,
                'amount_paid' => (float) $invoice->amount_paid,
                'credited_total' => (float) $invoice->credited_total,
                'balance_due' => (float) $invoice->balance_due,
                'notes' => $invoice->notes,
                'terms' => $invoice->terms,
                'sent_at' => $invoice->sent_at?->format('Y-m-d H:i'),
                'voided_at' => $invoice->voided_at?->format('Y-m-d H:i'),
                'void_reason' => $invoice->void_reason,
                'created_by' => $invoice->creator?->name,
                'items' => $invoice->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'product_label' => $item->product ? ($item->product->sku ? "{$item->product->sku} — {$item->product->name}" : $item->product->name) : null,
                    'description' => $item->description,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'discount_amount' => (float) $item->discount_amount,
                    'tax_label' => $item->taxRate ? "{$item->taxRate->code} ({$item->tax_rate_snapshot}%)" : ((float) $item->tax_rate_snapshot > 0 ? "{$item->tax_rate_snapshot}%" : 'None'),
                    'account_label' => $item->account ? "{$item->account->code} — {$item->account->name}" : '4000 — Service Revenue',
                    'line_subtotal' => (float) $item->line_subtotal,
                    'line_tax' => (float) $item->line_tax,
                    'line_total' => (float) $item->line_total,
                ])->all(),
                'payments' => $invoice->payments->map(fn ($p): array => [
                    'id' => $p->id,
                    'payment_number' => $p->payment_number,
                    'payment_date' => $p->payment_date->toDateString(),
                    'amount' => (float) $p->amount,
                    'withholding_amount' => (float) $p->withholding_amount,
                    'currency' => $p->currency,
                    'payment_method_label' => $p->payment_method->label(),
                    'reference' => $p->reference,
                    'withholding_reference' => $p->withholding_reference,
                    'deposit_account' => $p->depositAccount ? "{$p->depositAccount->code} — {$p->depositAccount->name}" : '—',
                    'recorded_by' => $p->recordedBy?->name,
                ])->all(),
                'credit_notes' => $invoice->creditNotes->map(fn ($cn): array => [
                    'id' => $cn->id,
                    'credit_note_number' => $cn->credit_note_number,
                    'issue_date' => $cn->issue_date->toDateString(),
                    'subtotal' => (float) $cn->subtotal,
                    'tax_total' => (float) $cn->tax_total,
                    'total' => (float) $cn->total,
                    'currency' => $cn->currency,
                    'reason' => $cn->reason,
                    'created_by' => $cn->creator?->name,
                ])->all(),
            ],
            'journal_entries' => $journalEntries,
            'payment_methods' => array_map(
                fn (PaymentMethod $m): array => ['value' => $m->value, 'label' => $m->label()],
                PaymentMethod::cases(),
            ),
            'deposit_accounts' => FinanceAccount::query()
                ->active()
                ->where('type', AccountType::Asset->value)
                ->whereNotIn('code', ['1100', '1150'])
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => ['id' => $a->id, 'label' => "{$a->code} — {$a->name}"])
                ->all(),
            'can' => [
                'update' => $actor->can('update', $invoice),
                'send' => $actor->can('send', $invoice),
                'record_payment' => $actor->can('recordPayment', $invoice),
                'issue_credit_note' => $actor->can('issueCreditNote', $invoice),
                'void' => $actor->can('void', $invoice),
            ],
        ]);
    }

    public function edit(Request $request, FinanceInvoice $invoice): Response
    {
        $invoice->load('items');

        return Inertia::render('finance/invoices/form', [
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'customer_id' => $invoice->customer_id,
                'opportunity_id' => $invoice->opportunity_id,
                'project_id' => $invoice->project_id,
                'cost_center_id' => $invoice->cost_center_id,
                'issue_date' => $invoice->issue_date->toDateString(),
                'due_date' => $invoice->due_date->toDateString(),
                'currency' => $invoice->currency,
                'notes' => $invoice->notes ?? '',
                'terms' => $invoice->terms ?? '',
                'items' => $invoice->items->map(fn ($item): array => [
                    'product_id' => $item->product_id ? (string) $item->product_id : '',
                    'description' => $item->description,
                    'quantity' => (string) (float) $item->quantity,
                    'unit_price' => (string) (float) $item->unit_price,
                    'discount_amount' => (string) (float) $item->discount_amount,
                    'tax_rate_id' => $item->tax_rate_id ? (string) $item->tax_rate_id : '',
                    'account_id' => $item->account_id ? (string) $item->account_id : '',
                ])->all(),
            ],
            'initial_opportunity_id' => null,
            ...$this->formOptions(),
        ]);
    }

    public function update(FinanceInvoiceRequest $request, FinanceInvoice $invoice): RedirectResponse
    {
        $updated = $this->invoices->updateDraft($invoice, $request->validated());

        return redirect()
            ->route('finance.invoices.show', $updated)
            ->with('status', "Invoice {$updated->invoice_number} updated.");
    }

    public function send(Request $request, FinanceInvoice $invoice): RedirectResponse
    {
        $sent = $this->invoices->send($invoice, $request->user());

        return back()->with('status', "Invoice {$sent->invoice_number} issued and posted to the ledger.");
    }

    public function recordPayment(FinancePaymentRequest $request, FinanceInvoice $invoice): RedirectResponse
    {
        $payment = $this->invoices->recordPayment($invoice, $request->validated(), $request->user());

        return back()->with('status', "Payment {$payment->payment_number} recorded.");
    }

    public function issueCreditNote(FinanceCreditNoteRequest $request, FinanceInvoice $invoice): RedirectResponse
    {
        $creditNote = $this->invoices->issueCreditNote($invoice, $request->validated(), $request->user());

        return back()->with('status', "Credit Note {$creditNote->credit_note_number} issued and posted to the ledger.");
    }

    public function void(Request $request, FinanceInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $voided = $this->invoices->void($invoice, (string) $data['reason'], $request->user());

        return back()->with('status', "Invoice {$voided->invoice_number} voided.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        $opportunities = Opportunity::query()
            ->with(['lineItems' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->where(function ($q): void {
                $q->where('opportunity_status', 'won')
                    ->orWhereHas('stage', fn ($stage) => $stage->where('is_won', true));
            })
            ->orderByDesc('id')
            ->limit(300)
            ->get(['id', 'number', 'name', 'customer_id', 'currency', 'estimated_amount']);

        $invoicedByOpportunity = FinanceInvoice::query()
            ->whereNotNull('opportunity_id')
            ->whereIn('opportunity_id', $opportunities->pluck('id'))
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->selectRaw('opportunity_id, COUNT(*) as invoiced_count, SUM(total) as invoiced_total')
            ->groupBy('opportunity_id')
            ->get()
            ->keyBy('opportunity_id');

        return [
            'customers' => Customer::query()
                ->with(['organization:id,name', 'contact:id,first_name,last_name'])
                ->orderBy('id')
                ->limit(500)
                ->get()
                ->map(fn (Customer $c): array => [
                    'id' => $c->id,
                    'label' => $this->customerLabel($c),
                ])
                ->all(),
            'opportunities' => $opportunities
                ->map(function (Opportunity $o) use ($invoicedByOpportunity): array {
                    $billing = $invoicedByOpportunity->get($o->id);

                    return [
                        'id' => $o->id,
                        'label' => "{$o->number} — {$o->name}",
                        'name' => $o->name,
                        'customer_id' => $o->customer_id,
                        'currency' => $o->currency ?: 'ETB',
                        'estimated_amount' => (float) ($o->estimated_amount ?? 0),
                        'invoiced_count' => (int) ($billing?->invoiced_count ?? 0),
                        'invoiced_total' => (float) ($billing?->invoiced_total ?? 0),
                        'line_items' => $o->lineItems->map(fn ($li): array => [
                            'product_id' => $li->product_id ? (string) $li->product_id : '',
                            'description' => trim(implode(' — ', array_filter([$li->product_name, $li->description]))),
                            'quantity' => (string) (float) $li->quantity,
                            'unit_price' => (string) round((float) $li->unit_price, 2),
                            'discount_amount' => (string) round((float) ($li->discount_amount ?? 0), 2),
                        ])->all(),
                    ];
                })
                ->all(),
            'products' => Product::query()
                ->where('is_active', true)
                ->with(['plans' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('name')])
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'sku', 'name', 'description', 'unit_price', 'currency'])
                ->map(fn (Product $p): array => [
                    'id' => $p->id,
                    'label' => $p->sku ? "{$p->sku} — {$p->name}" : $p->name,
                    'name' => $p->name,
                    'description' => $p->description ?? '',
                    'unit_price' => (string) round((float) $p->unit_price, 2),
                    'currency' => $p->currency ?: 'ETB',
                    'plans' => $p->plans->map(fn (ProductPlan $plan): array => [
                        'id' => $plan->id,
                        'name' => $plan->name,
                        'billing_cycle' => $plan->billing_cycle,
                        'unit_price' => (string) round((float) $plan->unit_price, 2),
                        'currency' => $plan->currency ?: ($p->currency ?: 'ETB'),
                    ])->values()->all(),
                ])
                ->all(),
            'projects' => Project::query()
                ->orderBy('name')
                ->limit(300)
                ->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p): array => [
                    'id' => $p->id,
                    'label' => $p->project_number ? "{$p->project_number} — {$p->name}" : $p->name,
                ])
                ->all(),
            'cost_centers' => FinanceCostCenter::query()
                ->active()
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceCostCenter $c): array => ['id' => $c->id, 'label' => "{$c->code} — {$c->name}"])
                ->all(),
            'tax_rates' => FinanceTaxRate::query()
                ->active()
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'rate', 'is_inclusive', 'is_default'])
                ->map(fn (FinanceTaxRate $t): array => [
                    'id' => $t->id,
                    'label' => "{$t->code} — {$t->name} (".rtrim(rtrim((string) $t->rate, '0'), '.').'%)',
                    'rate' => (float) $t->rate,
                    'is_inclusive' => (bool) $t->is_inclusive,
                    'is_default' => (bool) $t->is_default,
                ])
                ->all(),
            'revenue_accounts' => FinanceAccount::query()
                ->active()
                ->where('type', AccountType::Revenue->value)
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => ['id' => $a->id, 'label' => "{$a->code} — {$a->name}"])
                ->all(),
        ];
    }

    private function customerLabel(?Customer $customer): string
    {
        if ($customer === null) {
            return 'Unknown Customer';
        }

        $name = $customer->organization?->name ?? $customer->contact?->fullName();

        return $name ? "{$name} ({$customer->number})" : (string) $customer->number;
    }
}
