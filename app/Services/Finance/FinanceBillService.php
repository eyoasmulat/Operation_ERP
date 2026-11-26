<?php

namespace App\Services\Finance;

use App\Enums\Finance\BillStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceBill;
use App\Models\FinanceBillItem;
use App\Models\FinanceBillPayment;
use App\Models\FinanceTaxRate;
use App\Models\FinanceVendor;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceBillService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly FinanceJournalService $journals,
        private readonly AuditTrail $audit,
        private readonly FinanceNotificationService $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createVendor(array $data, User $actor): FinanceVendor
    {
        return FinanceVendor::query()->create([
            'vendor_number' => $this->ids->next('finance_vendor'),
            'name' => trim((string) $data['name']),
            'tax_id' => isset($data['tax_id']) ? trim((string) $data['tax_id']) ?: null : null,
            'email' => isset($data['email']) ? trim((string) $data['email']) ?: null : null,
            'phone' => isset($data['phone']) ? trim((string) $data['phone']) ?: null : null,
            'address' => isset($data['address']) ? trim((string) $data['address']) ?: null : null,
            'default_expense_account_id' => ! empty($data['default_expense_account_id']) ? (int) $data['default_expense_account_id'] : null,
            'payment_terms_days' => isset($data['payment_terms_days']) && $data['payment_terms_days'] !== '' ? (int) $data['payment_terms_days'] : 30,
            'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
            'is_active' => true,
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
            'created_by' => $actor->getKey(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateVendor(FinanceVendor $vendor, array $data): FinanceVendor
    {
        $vendor->update([
            'name' => trim((string) $data['name']),
            'tax_id' => isset($data['tax_id']) ? trim((string) $data['tax_id']) ?: null : null,
            'email' => isset($data['email']) ? trim((string) $data['email']) ?: null : null,
            'phone' => isset($data['phone']) ? trim((string) $data['phone']) ?: null : null,
            'address' => isset($data['address']) ? trim((string) $data['address']) ?: null : null,
            'default_expense_account_id' => ! empty($data['default_expense_account_id']) ? (int) $data['default_expense_account_id'] : null,
            'payment_terms_days' => isset($data['payment_terms_days']) && $data['payment_terms_days'] !== '' ? (int) $data['payment_terms_days'] : 30,
            'currency' => strtoupper(trim((string) ($data['currency'] ?? $vendor->currency ?? 'ETB'))),
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
        ]);

        return $vendor->fresh();
    }

    public function setVendorActive(FinanceVendor $vendor, bool $active): FinanceVendor
    {
        $vendor->update(['is_active' => $active]);

        return $vendor->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(array $data, User $actor): FinanceBill
    {
        return DB::transaction(function () use ($data, $actor): FinanceBill {
            $recurring = $this->resolveRecurringAttributes($data);

            $bill = FinanceBill::query()->create([
                'bill_number' => $this->ids->next('finance_bill'),
                'vendor_reference' => isset($data['vendor_reference']) ? trim((string) $data['vendor_reference']) ?: null : null,
                'vendor_id' => (int) $data['vendor_id'],
                'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
                'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'bill_date' => $data['bill_date'],
                'due_date' => $data['due_date'],
                'status' => BillStatus::Draft->value,
                'billing_cycle' => $recurring['billing_cycle'],
                'next_bill_date' => $recurring['next_bill_date'],
                'recurring_ends_on' => $recurring['recurring_ends_on'],
                'recurring_active' => $recurring['recurring_active'],
                'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'created_by' => $actor->getKey(),
            ]);

            $this->syncItemsAndTotals($bill, $data['items']);

            return $bill->fresh(['items', 'vendor']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(FinanceBill $bill, array $data): FinanceBill
    {
        return DB::transaction(function () use ($bill, $data): FinanceBill {
            $locked = FinanceBill::query()->lockForUpdate()->findOrFail($bill->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'bill' => 'Only draft vendor bills can be edited.',
                ]);
            }

            $recurring = $this->resolveRecurringAttributes($data);

            $locked->update([
                'vendor_reference' => isset($data['vendor_reference']) ? trim((string) $data['vendor_reference']) ?: null : null,
                'vendor_id' => (int) $data['vendor_id'],
                'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
                'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'bill_date' => $data['bill_date'],
                'due_date' => $data['due_date'],
                'billing_cycle' => $recurring['billing_cycle'],
                'next_bill_date' => $recurring['next_bill_date'],
                'recurring_ends_on' => $recurring['recurring_ends_on'],
                'recurring_active' => $recurring['recurring_active'],
                'currency' => strtoupper(trim((string) ($data['currency'] ?? $locked->currency ?? 'ETB'))),
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
            ]);

            $this->syncItemsAndTotals($locked, $data['items']);

            return $locked->fresh(['items', 'vendor']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{billing_cycle: string, next_bill_date: ?string, recurring_ends_on: ?string, recurring_active: bool}
     */
    private function resolveRecurringAttributes(array $data): array
    {
        $cycle = (string) ($data['billing_cycle'] ?? 'one_time');
        if (! in_array($cycle, FinanceBill::BILLING_CYCLES, true)) {
            $cycle = 'one_time';
        }

        if ($cycle === 'one_time') {
            return [
                'billing_cycle' => 'one_time',
                'next_bill_date' => null,
                'recurring_ends_on' => null,
                'recurring_active' => false,
            ];
        }

        $nextDate = ! empty($data['next_bill_date'])
            ? (string) $data['next_bill_date']
            : FinanceRecurringBillService::nextDateForCycle(CarbonImmutable::parse((string) $data['bill_date']), $cycle);

        $endsOn = ! empty($data['recurring_ends_on']) ? (string) $data['recurring_ends_on'] : null;

        return [
            'billing_cycle' => $cycle,
            'next_bill_date' => $nextDate,
            'recurring_ends_on' => $endsOn,
            'recurring_active' => true,
        ];
    }

    /**
     * Post a draft vendor bill to Accounts Payable (DR Expense + DR Input VAT / CR 2000 AP).
     */
    public function post(FinanceBill $bill, User $actor): FinanceBill
    {
        return DB::transaction(function () use ($bill, $actor): FinanceBill {
            $locked = FinanceBill::query()->lockForUpdate()->with(['items.taxRate', 'vendor'])->findOrFail($bill->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'bill' => 'Only draft bills can be posted to the ledger.',
                ]);
            }

            if ($locked->items->isEmpty() || (float) $locked->total <= 0) {
                throw ValidationException::withMessages([
                    'bill' => 'Bill must have at least one line item with a positive total.',
                ]);
            }

            $apAccount = $this->requireAccountByCode('2000', 'Accounts Payable (2000)');
            $defaultExpenseAccount = $locked->vendor?->default_expense_account_id
                ? FinanceAccount::query()->find($locked->vendor->default_expense_account_id)
                : null;
            $fallbackExpenseAccount = $defaultExpenseAccount ?? $this->requireAccountByCode('5000', 'Operating Expenses (5000)');
            $inputVatAccount = $this->requireAccountByCode('1160', 'Input VAT Receivable (1160)');

            $journalLines = [];

            foreach ($locked->items as $item) {
                $lineSubtotal = round((float) $item->line_subtotal, 2);
                $lineTax = round((float) $item->line_tax, 2);

                if ($lineSubtotal > 0) {
                    $journalLines[] = [
                        'account_id' => $item->account_id ?: $fallbackExpenseAccount->id,
                        'cost_center_id' => $locked->cost_center_id,
                        'description' => $item->description,
                        'debit' => $lineSubtotal,
                        'credit' => 0,
                    ];
                }

                if ($lineTax > 0) {
                    $journalLines[] = [
                        'account_id' => $inputVatAccount->id,
                        'cost_center_id' => $locked->cost_center_id,
                        'description' => "Input Tax — {$locked->bill_number}",
                        'debit' => $lineTax,
                        'credit' => 0,
                    ];
                }
            }

            $journalLines[] = [
                'account_id' => $apAccount->id,
                'cost_center_id' => $locked->cost_center_id,
                'description' => "AP — {$locked->bill_number}",
                'debit' => 0,
                'credit' => round((float) $locked->total, 2),
            ];

            $journal = $this->journals->post(
                entryDate: $locked->bill_date,
                description: "Vendor Bill {$locked->bill_number}".($locked->vendor ? " ({$locked->vendor->name})" : ''),
                lines: $journalLines,
                actor: $actor,
                referenceType: 'bill',
                referenceId: (int) $locked->id,
                currency: $locked->currency,
            );

            $locked->update([
                'status' => BillStatus::Posted->value,
                'posted_at' => now(),
                'journal_entry_id' => $journal->id,
            ]);

            $this->audit->record(
                'finance_bill.posted',
                $locked,
                ['status' => BillStatus::Draft->value],
                ['status' => BillStatus::Posted->value, 'journal_entry_id' => $journal->id],
                null,
                $actor,
            );

            $costCenterId = $locked->cost_center_id;
            DB::afterCommit(fn () => $this->notifications->checkCostCenterBudget($costCenterId));

            return $locked->fresh(['items', 'vendor', 'journalEntry']);
        });
    }

    /**
     * Record a vendor bill payment (DR 2000 AP / CR Cash & Bank + CR 2150 WHT Payable if WHT deducted).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordPayment(FinanceBill $bill, array $data, User $actor): FinanceBillPayment
    {
        return DB::transaction(function () use ($bill, $data, $actor): FinanceBillPayment {
            $locked = FinanceBill::query()->lockForUpdate()->with('vendor')->findOrFail($bill->id);

            if ($locked->isDraft() || $locked->isVoid()) {
                throw ValidationException::withMessages([
                    'amount' => 'Payments can only be recorded against posted vendor bills.',
                ]);
            }

            if ($locked->isPaid() || (float) $locked->balance_due <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'This vendor bill is already fully paid.',
                ]);
            }

            $amount = round((float) $data['amount'], 2);
            $whtAmount = round((float) ($data['withholding_amount'] ?? 0), 2);
            $whtReference = isset($data['withholding_reference']) ? trim((string) $data['withholding_reference']) ?: null : null;
            $settledAmount = round($amount + $whtAmount, 2);
            $balanceDue = round((float) $locked->balance_due, 2);

            if ($settledAmount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Total payment plus withholding tax must be greater than zero.',
                ]);
            }

            if ($whtAmount > 0 && $whtReference === null) {
                throw ValidationException::withMessages([
                    'withholding_reference' => 'A WHT certificate reference is required when withholding tax is deducted.',
                ]);
            }

            if ($settledAmount > round($balanceDue + 0.005, 2)) {
                throw ValidationException::withMessages([
                    'amount' => "Cash ({$amount}) + WHT ({$whtAmount}) = {$settledAmount} cannot exceed remaining balance ({$balanceDue}).",
                ]);
            }

            $paymentAccount = ! empty($data['payment_account_id'])
                ? FinanceAccount::query()->findOrFail((int) $data['payment_account_id'])
                : $this->requireAccountByCode('1000', 'Cash & Bank (1000)');

            if (in_array($paymentAccount->code, ['1100', '1150', '1160'], true)) {
                throw ValidationException::withMessages([
                    'payment_account_id' => 'Payment account must be a Cash or Bank account, not a Receivable account.',
                ]);
            }

            $apAccount = $this->requireAccountByCode('2000', 'Accounts Payable (2000)');
            $paymentNumber = $this->ids->next('finance_bill_payment');

            $journalLines = [
                [
                    'account_id' => $apAccount->id,
                    'cost_center_id' => $locked->cost_center_id,
                    'description' => "AP Settlement — {$locked->bill_number}",
                    'debit' => $settledAmount,
                    'credit' => 0,
                ],
            ];

            if ($amount > 0) {
                $journalLines[] = [
                    'account_id' => $paymentAccount->id,
                    'cost_center_id' => $locked->cost_center_id,
                    'description' => "Disbursement — {$locked->bill_number}",
                    'debit' => 0,
                    'credit' => $amount,
                ];
            }

            if ($whtAmount > 0) {
                $whtPayableAccount = $this->requireAccountByCode('2150', 'Withholding Tax Payable (2150)');
                $journalLines[] = [
                    'account_id' => $whtPayableAccount->id,
                    'cost_center_id' => $locked->cost_center_id,
                    'description' => "WHT Withheld ({$whtReference}) — {$locked->bill_number}",
                    'debit' => 0,
                    'credit' => $whtAmount,
                ];
            }

            $journal = $this->journals->post(
                entryDate: (string) $data['payment_date'],
                description: "Bill Payment {$paymentNumber} for {$locked->bill_number}",
                lines: $journalLines,
                actor: $actor,
                referenceType: 'bill_payment',
                referenceId: (int) $locked->id,
                currency: $locked->currency,
            );

            $payment = FinanceBillPayment::query()->create([
                'payment_number' => $paymentNumber,
                'bill_id' => $locked->id,
                'vendor_id' => $locked->vendor_id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'withholding_amount' => $whtAmount,
                'currency' => $locked->currency,
                'payment_method' => $data['payment_method'],
                'reference' => trim((string) $data['reference']),
                'withholding_reference' => $whtReference,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'payment_account_id' => $paymentAccount->id,
                'journal_entry_id' => $journal->id,
                'recorded_by' => $actor->getKey(),
            ]);

            $newAmountPaid = round((float) $locked->amount_paid + $settledAmount, 2);
            $newBalanceDue = max(0, round((float) $locked->total - $newAmountPaid, 2));
            $newStatus = $newBalanceDue <= 0 ? BillStatus::Paid : BillStatus::PartiallyPaid;

            $locked->update([
                'amount_paid' => $newAmountPaid,
                'balance_due' => $newBalanceDue,
                'status' => $newStatus->value,
            ]);

            $this->audit->record(
                'finance_bill_payment.recorded',
                $payment,
                null,
                [
                    'bill_id' => $locked->id,
                    'bill_number' => $locked->bill_number,
                    'amount' => $amount,
                    'withholding_amount' => $whtAmount,
                    'withholding_reference' => $whtReference,
                    'settled_amount' => $settledAmount,
                    'new_balance_due' => $newBalanceDue,
                ],
                null,
                $actor,
            );

            return $payment->load(['paymentAccount', 'journalEntry.lines.account']);
        });
    }

    public function void(FinanceBill $bill, string $reason, User $actor): FinanceBill
    {
        return DB::transaction(function () use ($bill, $reason, $actor): FinanceBill {
            $locked = FinanceBill::query()->lockForUpdate()->with('journalEntry.lines')->findOrFail($bill->id);

            if ($locked->isVoid()) {
                throw ValidationException::withMessages([
                    'bill' => 'This vendor bill is already voided.',
                ]);
            }

            if ((float) $locked->amount_paid > 0) {
                throw ValidationException::withMessages([
                    'bill' => 'Vendor bills with recorded payments cannot be voided.',
                ]);
            }

            $previousStatus = $locked->status->value;

            if ($locked->journalEntry !== null) {
                $this->journals->reverse(
                    original: $locked->journalEntry,
                    entryDate: now(),
                    description: "Reversal of voided bill {$locked->bill_number}",
                    actor: $actor,
                    referenceType: 'bill_void',
                    referenceId: (int) $locked->id,
                );
            }

            $locked->update([
                'status' => BillStatus::Void->value,
                'voided_at' => now(),
                'void_reason' => trim($reason),
                'balance_due' => 0,
            ]);

            $this->audit->record(
                'finance_bill.voided',
                $locked,
                ['status' => $previousStatus],
                ['status' => BillStatus::Void->value, 'reason' => trim($reason)],
                null,
                $actor,
            );

            return $locked->fresh();
        });
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncItemsAndTotals(FinanceBill $bill, array $items): void
    {
        $bill->items()->delete();

        $taxRateIds = collect($items)->pluck('tax_rate_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();
        $taxRates = $taxRateIds !== []
            ? FinanceTaxRate::query()->whereIn('id', $taxRateIds)->get()->keyBy('id')
            : collect();

        $subtotal = 0.0;
        $taxTotal = 0.0;

        foreach (array_values($items) as $index => $row) {
            $qty = round((float) $row['quantity'], 2);
            $unitPrice = round((float) $row['unit_price'], 2);
            $lineSubtotal = round($qty * $unitPrice, 2);

            /** @var FinanceTaxRate|null $taxRate */
            $taxRate = ! empty($row['tax_rate_id']) ? $taxRates->get((int) $row['tax_rate_id']) : null;
            $ratePercent = $taxRate ? (float) $taxRate->rate : 0.0;
            $lineTax = $ratePercent > 0 ? round($lineSubtotal * ($ratePercent / 100), 2) : 0.0;
            $lineTotal = round($lineSubtotal + $lineTax, 2);

            FinanceBillItem::query()->create([
                'bill_id' => $bill->id,
                'sort_order' => $index,
                'description' => trim((string) $row['description']),
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'tax_rate_id' => $taxRate?->id,
                'tax_rate_snapshot' => $ratePercent,
                'account_id' => ! empty($row['account_id']) ? (int) $row['account_id'] : null,
                'line_subtotal' => $lineSubtotal,
                'line_tax' => $lineTax,
                'line_total' => $lineTotal,
            ]);

            $subtotal = round($subtotal + $lineSubtotal, 2);
            $taxTotal = round($taxTotal + $lineTax, 2);
        }

        $total = round($subtotal + $taxTotal, 2);

        $bill->update([
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'total' => $total,
            'balance_due' => max(0, round($total - (float) $bill->amount_paid, 2)),
        ]);
    }

    private function requireAccountByCode(string $code, string $label): FinanceAccount
    {
        $account = FinanceAccount::query()->where('code', $code)->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'bill' => "Required Chart of Accounts entry {$label} is missing. Run FinanceFoundationSeeder.",
            ]);
        }

        return $account;
    }
}
