<?php

namespace App\Services\Finance;

use App\Models\ContractedService;
use App\Models\FinanceInvoice;
use App\Models\FinanceTaxRate;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class FinanceRecurringBillingService
{
    public function __construct(
        private readonly FinanceInvoiceService $invoices,
    ) {}

    public function dueCount(?CarbonInterface $asOf = null): int
    {
        $cutoff = ($asOf ?? now())->toDateString();

        return ContractedService::query()
            ->where('status', 'active')
            ->whereIn('billing_cycle', ['monthly', 'quarterly', 'yearly'])
            ->whereNotNull('next_billing_date')
            ->whereDate('next_billing_date', '<=', $cutoff)
            ->where(function ($q): void {
                $q->whereNull('ends_on')
                    ->orWhereColumn('next_billing_date', '<=', 'ends_on');
            })
            ->count();
    }

    /**
     * Generate draft invoices for all active recurring CRM Contracted Services due on or before $asOf.
     *
     * @return array{created: int, skipped: int, invoice_ids: list<int>}
     */
    public function generateDueInvoices(User $actor, ?CarbonInterface $asOf = null): array
    {
        $cutoff = ($asOf ?? now())->toDateString();

        $dueIds = ContractedService::query()
            ->where('status', 'active')
            ->whereIn('billing_cycle', ['monthly', 'quarterly', 'yearly'])
            ->whereNotNull('next_billing_date')
            ->whereDate('next_billing_date', '<=', $cutoff)
            ->where(function ($q): void {
                $q->whereNull('ends_on')
                    ->orWhereColumn('next_billing_date', '<=', 'ends_on');
            })
            ->orderBy('next_billing_date')
            ->pluck('id')
            ->all();

        $defaultTax = FinanceTaxRate::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->first();

        $created = 0;
        $skipped = 0;
        $invoiceIds = [];

        foreach ($dueIds as $serviceId) {
            $invoice = $this->billServiceId((int) $serviceId, $cutoff, $defaultTax, $actor);

            if ($invoice !== null) {
                $created++;
                $invoiceIds[] = $invoice->id;
            } else {
                $skipped++;
            }
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'invoice_ids' => $invoiceIds,
        ];
    }

    /**
     * Generate a single draft invoice for a specific due recurring contracted service.
     */
    public function generateForService(ContractedService $service, User $actor, ?CarbonInterface $asOf = null): ?FinanceInvoice
    {
        $cutoff = ($asOf ?? now())->toDateString();

        $defaultTax = FinanceTaxRate::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->first();

        return $this->billServiceId((int) $service->id, $cutoff, $defaultTax, $actor);
    }

    private function billServiceId(int $serviceId, string $cutoff, ?FinanceTaxRate $defaultTax, User $actor): ?FinanceInvoice
    {
        try {
            return DB::transaction(function () use ($serviceId, $cutoff, $defaultTax, $actor): ?FinanceInvoice {
                /** @var ContractedService|null $service */
                $service = ContractedService::query()
                    ->with('product:id,name')
                    ->lockForUpdate()
                    ->find($serviceId);

                if ($service === null
                    || $service->status !== 'active'
                    || ! $service->isRecurring()
                    || $service->next_billing_date === null
                    || $service->next_billing_date->toDateString() > $cutoff) {
                    return null;
                }

                if ($service->ends_on !== null && $service->next_billing_date->gt($service->ends_on)) {
                    $service->update(['next_billing_date' => null]);

                    return null;
                }

                $billingDate = $service->next_billing_date->copy();
                $periodKey = $billingDate->toDateString();

                $alreadyBilled = FinanceInvoice::query()
                    ->where('contracted_service_id', $service->id)
                    ->where('billing_period_key', $periodKey)
                    ->exists();

                if ($alreadyBilled) {
                    $this->advanceBillingDate($service, $billingDate);

                    return null;
                }

                $productName = $service->product?->name ?? 'Contracted Service';
                $tierSuffix = $service->plan_name ? " — {$service->plan_name}" : '';
                $cycleLabel = ucfirst($service->billing_cycle);
                $description = "{$productName}{$tierSuffix} ({$cycleLabel} — {$billingDate->format('M Y')})";

                $notes = "Recurring {$service->billing_cycle} billing for {$productName}{$tierSuffix}";
                if ($service->contract_reference) {
                    $notes .= " (Ref: {$service->contract_reference})";
                }

                $invoice = $this->invoices->createDraft([
                    'customer_id' => $service->customer_id,
                    'issue_date' => $billingDate->toDateString(),
                    'due_date' => $billingDate->copy()->addDays(15)->toDateString(),
                    'currency' => strtoupper($service->currency_code ?: 'ETB'),
                    'notes' => $notes,
                    'items' => [
                        [
                            'product_id' => $service->product_id,
                            'description' => $description,
                            'quantity' => (float) ($service->quantity ?: 1),
                            'unit_price' => (float) ($service->unit_price ?: 0),
                            'tax_rate_id' => $defaultTax?->id,
                        ],
                    ],
                ], $actor);

                $invoice->update([
                    'contracted_service_id' => $service->id,
                    'billing_period_key' => $periodKey,
                ]);

                $this->advanceBillingDate($service, $billingDate);

                return $invoice;
            });
        } catch (QueryException $e) {
            if (str_contains(strtolower($e->getMessage()), 'unique') || $e->getCode() === '23000') {
                return null;
            }

            throw $e;
        }
    }

    private function advanceBillingDate(ContractedService $service, CarbonInterface $billedDate): void
    {
        $next = match ($service->billing_cycle) {
            'monthly' => $billedDate->copy()->addMonthNoOverflow(),
            'quarterly' => $billedDate->copy()->addMonthsNoOverflow(3),
            'yearly' => $billedDate->copy()->addYearNoOverflow(),
            default => null,
        };

        if ($next !== null && $service->ends_on !== null && $next->gt($service->ends_on)) {
            $next = null;
        }

        $service->update([
            'next_billing_date' => $next?->toDateString(),
            'last_billed_at' => now(),
        ]);
    }
}
