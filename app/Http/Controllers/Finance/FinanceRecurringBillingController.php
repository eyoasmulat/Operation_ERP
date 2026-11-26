<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\ContractedService;
use App\Services\Finance\FinanceRecurringBillingService;
use App\Services\Finance\FinanceTableExportService;
use App\Support\DataTableHtml;
use App\Support\EthiopianCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class FinanceRecurringBillingController extends Controller
{
    public function __construct(
        private readonly FinanceRecurringBillingService $recurring,
    ) {}

    public function index(Request $request): Response
    {
        $today = now()->toDateString();
        $expiringCutoff = now()->addDays(30)->toDateString();

        $services = ContractedService::query()
            ->with([
                'customer.organization:id,name',
                'customer.contact:id,first_name,last_name',
                'product:id,name,sku',
                'plan:id,name',
            ])
            ->whereIn('billing_cycle', ['monthly', 'quarterly', 'yearly'])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 WHEN status = 'pending' THEN 1 WHEN status = 'suspended' THEN 2 ELSE 3 END")
            ->orderBy('next_billing_date')
            ->orderByDesc('id')
            ->get();

        $activeCount = 0;
        $dueNowCount = 0;
        $expiringSoonCount = 0;
        $estimatedMrr = 0.0;

        $rows = $services->map(function (ContractedService $service) use (
            $today,
            $expiringCutoff,
            &$activeCount,
            &$dueNowCount,
            &$expiringSoonCount,
            &$estimatedMrr,
        ): array {
            $qty = (float) ($service->quantity ?: 1);
            $unitPrice = (float) ($service->unit_price ?: 0);
            $periodTotal = round($qty * $unitPrice, 2);

            $monthlyEquivalent = match ($service->billing_cycle) {
                'monthly' => $periodTotal,
                'quarterly' => round($periodTotal / 3, 2),
                'yearly' => round($periodTotal / 12, 2),
                default => 0.0,
            };

            $nextDate = $service->next_billing_date?->toDateString();
            $endsOn = $service->ends_on?->toDateString();
            $isActive = $service->status === 'active';

            $isDue = $isActive
                && $nextDate !== null
                && $nextDate <= $today
                && ($endsOn === null || $nextDate <= $endsOn);

            $isExpiringSoon = $isActive
                && $endsOn !== null
                && $endsOn >= $today
                && $endsOn <= $expiringCutoff;

            if ($isActive) {
                $activeCount++;
                $estimatedMrr = round($estimatedMrr + $monthlyEquivalent, 2);
            }
            if ($isDue) {
                $dueNowCount++;
            }
            if ($isExpiringSoon) {
                $expiringSoonCount++;
            }

            $customerName = $service->customer?->organization?->name
                ?? $service->customer?->contact?->fullName()
                ?? ('Customer #'.$service->customer_id);

            return [
                'id' => $service->id,
                'customer_id' => $service->customer_id,
                'customer_name' => $customerName,
                'product_name' => $service->product?->name ?? 'Contracted Service',
                'plan_name' => $service->plan_name ?? $service->plan?->name,
                'contract_reference' => $service->contract_reference,
                'billing_cycle' => $service->billing_cycle,
                'status' => $service->status,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'period_total' => $periodTotal,
                'monthly_equivalent' => $monthlyEquivalent,
                'currency_code' => strtoupper($service->currency_code ?: 'ETB'),
                'starts_on' => $service->starts_on?->toDateString(),
                'ends_on' => $endsOn,
                'next_billing_date' => $nextDate,
                'last_billed_at' => $service->last_billed_at?->toDateString(),
                'is_due' => $isDue,
                'is_expiring_soon' => $isExpiringSoon,
            ];
        })->all();

        return Inertia::render('finance/recurring-billing/index', [
            'subscriptions' => $rows,
            'summary' => [
                'active_count' => $activeCount,
                'due_now_count' => $dueNowCount,
                'expiring_soon_count' => $expiringSoonCount,
                'estimated_mrr' => $estimatedMrr,
            ],
            'can' => [
                'create' => $request->user()->can('finance_invoices.create'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $today = now()->toDateString();
        $expiringCutoff = now()->addDays(30)->toDateString();
        $canCreate = $request->user()->can('finance_invoices.create');
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = $this->filteredRecurringQuery($request, $today, $expiringCutoff);

        return DataTables::eloquent($query)
            ->addColumn('customer_name', function (ContractedService $s): string {
                $name = $this->customerName($s);
                $ref = $s->contract_reference
                    ? '<div class="font-mono text-[11px] text-muted-foreground">Ref: '.e($s->contract_reference).'</div>'
                    : '';

                return '<a data-inertia-link href="/crm/customers/'.$s->customer_id.'" class="font-semibold text-primary hover:underline">'.e($name).'</a>'.$ref;
            })
            ->addColumn('product_tier', function (ContractedService $s): string {
                $product = $s->product?->name ?? 'Contracted Service';
                $plan = $s->plan_name ?? $s->plan?->name;
                $badge = $plan
                    ? ' <span class="ml-1 inline-flex rounded bg-muted px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground">'.e($plan).'</span>'
                    : '';

                return '<span class="font-medium text-foreground">'.e($product).'</span>'.$badge;
            })
            ->editColumn('billing_cycle', fn (ContractedService $s): string => DataTableHtml::badge(ucfirst($s->billing_cycle), 'slate'))
            ->addColumn('amount_display', function (ContractedService $s): string {
                $qty = (float) ($s->quantity ?: 1);
                $price = (float) ($s->unit_price ?: 0);
                $total = round($qty * $price, 2);
                $ccy = strtoupper($s->currency_code ?: 'ETB');

                return '<div class="font-mono text-xs font-semibold text-foreground">'.e(number_format($total, 2).' '.$ccy).'</div>'
                    .'<div class="font-mono text-[11px] text-muted-foreground">'.e($qty.' × '.number_format($price, 2)).'</div>';
            })
            ->editColumn('next_billing_date', function (ContractedService $s) use ($today, $expiringCutoff, $calendarMode): string {
                $nextDate = $s->next_billing_date?->toDateString();
                $endsOn = $s->ends_on?->toDateString();
                $isDue = $s->status === 'active'
                    && $nextDate !== null
                    && $nextDate <= $today
                    && ($endsOn === null || $nextDate <= $endsOn);
                $isExpiring = $s->status === 'active'
                    && $endsOn !== null
                    && $endsOn >= $today
                    && $endsOn <= $expiringCutoff;

                $formatted = $nextDate !== null ? EthiopianCalendar::formatForMode($nextDate, $calendarMode) : '—';
                $dueBadge = $isDue ? ' <span class="ml-1 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Due</span>' : '';
                $endsLine = $endsOn !== null
                    ? '<div class="text-[11px] '.($isExpiring ? 'font-medium text-rose-600' : 'text-muted-foreground').'">Ends '.e(EthiopianCalendar::formatForMode($endsOn, $calendarMode)).'</div>'
                    : '';

                return '<span class="font-mono text-xs text-foreground">'.e($formatted).'</span>'.$dueBadge.$endsLine;
            })
            ->editColumn('status', function (ContractedService $s): string {
                $tone = match ($s->status) {
                    'active' => 'green',
                    'suspended' => 'amber',
                    'pending' => 'blue',
                    'cancelled' => 'red',
                    default => 'slate',
                };
                $label = $s->status === 'suspended' ? 'Paused' : ucfirst($s->status);

                return DataTableHtml::badge($label, $tone);
            })
            ->addColumn('actions', function (ContractedService $s) use ($canCreate, $today): string {
                if (! $canCreate) {
                    return '';
                }

                $nextDate = $s->next_billing_date?->toDateString();
                $endsOn = $s->ends_on?->toDateString();
                $isDue = $s->status === 'active'
                    && $nextDate !== null
                    && $nextDate <= $today
                    && ($endsOn === null || $nextDate <= $endsOn);

                $buttons = [];

                if ($isDue) {
                    $buttons[] = DataTableHtml::action('bill-now', 'Bill Now', ['id' => $s->id], 'primary');
                }

                if ($s->status === 'active') {
                    $buttons[] = DataTableHtml::deactivateAction(['id' => $s->id], 'Pause subscription');
                } elseif (in_array($s->status, ['suspended', 'pending'], true)) {
                    $buttons[] = DataTableHtml::activateAction(['id' => $s->id], 'Resume subscription');
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['customer_name', 'product_tier', 'billing_cycle', 'amount_display', 'next_billing_date', 'status', 'actions'])
            ->only(['customer_name', 'product_tier', 'billing_cycle', 'amount_display', 'next_billing_date', 'status', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $today = now()->toDateString();
        $expiringCutoff = now()->addDays(30)->toDateString();
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = $this->filteredRecurringQuery($request, $today, $expiringCutoff);

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'recurring-billing',
            sheetTitle: 'Recurring Billing',
            headers: ['Customer', 'Product', 'Tier', 'Contract Ref', 'Cycle', 'Qty', 'Unit Price', 'Period Total', 'Currency', 'Next Billing Date', 'Ends On', 'Status'],
            rowMapper: function ($model) use ($calendarMode): array {
                /** @var ContractedService $s */
                $s = $model;
                $qty = (float) ($s->quantity ?: 1);
                $price = (float) ($s->unit_price ?: 0);

                return [
                    $this->customerName($s),
                    $s->product?->name ?? 'Contracted Service',
                    $s->plan_name ?? $s->plan?->name ?? '',
                    $s->contract_reference ?? '',
                    ucfirst($s->billing_cycle),
                    $qty,
                    number_format($price, 2, '.', ''),
                    number_format(round($qty * $price, 2), 2, '.', ''),
                    strtoupper($s->currency_code ?: 'ETB'),
                    $s->next_billing_date ? EthiopianCalendar::formatForMode($s->next_billing_date, $calendarMode) : '',
                    $s->ends_on ? EthiopianCalendar::formatForMode($s->ends_on, $calendarMode) : '',
                    $s->status === 'suspended' ? 'Paused' : ucfirst($s->status),
                ];
            },
        );
    }

    /**
     * @return Builder<ContractedService>
     */
    private function filteredRecurringQuery(Request $request, string $today, string $expiringCutoff): Builder
    {
        $statusFilter = trim((string) $request->query('status', 'all'));
        $cycleFilter = trim((string) $request->query('billing_cycle', 'all'));

        return ContractedService::query()
            ->with([
                'customer.organization:id,name',
                'customer.contact:id,first_name,last_name',
                'product:id,name,sku',
                'plan:id,name',
            ])
            ->whereIn('billing_cycle', ['monthly', 'quarterly', 'yearly'])
            ->when($cycleFilter !== '' && $cycleFilter !== 'all', fn ($q) => $q->where('billing_cycle', $cycleFilter))
            ->when($statusFilter === 'due', function ($q) use ($today): void {
                $q->where('status', 'active')
                    ->whereNotNull('next_billing_date')
                    ->whereDate('next_billing_date', '<=', $today)
                    ->where(fn ($sub) => $sub->whereNull('ends_on')->orWhereColumn('next_billing_date', '<=', 'ends_on'));
            })
            ->when($statusFilter === 'expiring', function ($q) use ($today, $expiringCutoff): void {
                $q->where('status', 'active')
                    ->whereNotNull('ends_on')
                    ->whereDate('ends_on', '>=', $today)
                    ->whereDate('ends_on', '<=', $expiringCutoff);
            })
            ->when(! in_array($statusFilter, ['', 'all', 'due', 'expiring'], true), fn ($q) => $q->where('status', $statusFilter))
            ->orderBy('next_billing_date')
            ->orderByDesc('id');
    }

    private function customerName(ContractedService $service): string
    {
        return $service->customer?->organization?->name
            ?? $service->customer?->contact?->fullName()
            ?? ('Customer #'.$service->customer_id);
    }

    public function generate(Request $request): RedirectResponse
    {
        $result = $this->recurring->generateDueInvoices($request->user());

        if ($result['created'] === 0) {
            return back()->with('status', 'No due recurring subscriptions found to invoice.');
        }

        return back()->with('status', "Generated {$result['created']} draft recurring invoice(s). Review and post them from Finance → Invoices.");
    }

    public function generateSingle(Request $request, ContractedService $service): RedirectResponse
    {
        $invoice = $this->recurring->generateForService($service, $request->user());

        if ($invoice === null) {
            return back()->with('error', 'This subscription is not currently due for billing or was already invoiced for this cycle.');
        }

        return redirect()
            ->route('finance.invoices.show', $invoice)
            ->with('status', "Generated draft invoice {$invoice->invoice_number} for this subscription.");
    }

    public function updateStatus(Request $request, ContractedService $service): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);

        if (! $service->isRecurring()) {
            return back()->with('error', 'Only recurring subscriptions can be managed here.');
        }

        $service->update(['status' => $data['status']]);

        $label = $data['status'] === 'active' ? 'resumed' : 'paused';

        return back()->with('status', "Subscription {$label}.");
    }
}
