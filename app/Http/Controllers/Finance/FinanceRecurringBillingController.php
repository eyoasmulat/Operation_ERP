<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\ContractedService;
use App\Services\Finance\FinanceRecurringBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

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
