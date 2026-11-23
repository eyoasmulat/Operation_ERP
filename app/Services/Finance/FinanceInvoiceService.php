<?php

namespace App\Services\Finance;

use App\Enums\Finance\InvoiceStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceBilledTimeEntry;
use App\Models\FinanceCreditNote;
use App\Models\FinanceInvoice;
use App\Models\FinanceInvoiceItem;
use App\Models\FinancePayment;
use App\Models\FinanceTaxRate;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceInvoiceService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly FinanceJournalService $journals,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(array $data, User $actor): FinanceInvoice
    {
        return DB::transaction(function () use ($data, $actor): FinanceInvoice {
            [$items, $subtotal, $taxTotal, $total] = $this->prepareItems((array) ($data['items'] ?? []));

            $invoice = FinanceInvoice::query()->create([
                'invoice_number' => $this->ids->next('finance_invoice'),
                'customer_id' => (int) $data['customer_id'],
                'opportunity_id' => ! empty($data['opportunity_id']) ? (int) $data['opportunity_id'] : null,
                'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
                'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'issue_date' => $data['issue_date'],
                'due_date' => $data['due_date'],
                'status' => InvoiceStatus::Draft->value,
                'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
                'subtotal' => $subtotal,
                'tax_total' => $taxTotal,
                'total' => $total,
                'amount_paid' => 0,
                'balance_due' => $total,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'terms' => isset($data['terms']) ? trim((string) $data['terms']) ?: null : null,
                'created_by' => $actor->getKey(),
            ]);

            foreach ($items as $index => $item) {
                FinanceInvoiceItem::query()->create([
                    'invoice_id' => $invoice->id,
                    'sort_order' => $index,
                    ...$item,
                ]);
            }

            return $invoice->load(['items.taxRate', 'items.account']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(FinanceInvoice $invoice, array $data): FinanceInvoice
    {
        return DB::transaction(function () use ($invoice, $data): FinanceInvoice {
            $locked = FinanceInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'invoice' => 'Only draft invoices can be edited.',
                ]);
            }

            [$items, $subtotal, $taxTotal, $total] = $this->prepareItems((array) ($data['items'] ?? []));

            $locked->update([
                'customer_id' => (int) $data['customer_id'],
                'opportunity_id' => ! empty($data['opportunity_id']) ? (int) $data['opportunity_id'] : null,
                'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
                'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'issue_date' => $data['issue_date'],
                'due_date' => $data['due_date'],
                'currency' => strtoupper(trim((string) ($data['currency'] ?? $locked->currency ?? 'ETB'))),
                'subtotal' => $subtotal,
                'tax_total' => $taxTotal,
                'total' => $total,
                'balance_due' => $total,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'terms' => isset($data['terms']) ? trim((string) $data['terms']) ?: null : null,
            ]);

            $locked->items()->delete();

            foreach ($items as $index => $item) {
                FinanceInvoiceItem::query()->create([
                    'invoice_id' => $locked->id,
                    'sort_order' => $index,
                    ...$item,
                ]);
            }

            return $locked->fresh(['items.taxRate', 'items.account']);
        });
    }

    public function send(FinanceInvoice $invoice, User $actor): FinanceInvoice
    {
        return DB::transaction(function () use ($invoice, $actor): FinanceInvoice {
            $locked = FinanceInvoice::query()->lockForUpdate()->with(['items.taxRate', 'items.account'])->findOrFail($invoice->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'invoice' => 'Only draft invoices can be issued.',
                ]);
            }

            if ((float) $locked->total <= 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'Cannot issue an invoice with zero total.',
                ]);
            }

            $arAccount = $this->requireAccountByCode('1100', 'Accounts Receivable (1100)');
            $defaultRevenueAccount = $this->requireAccountByCode('4000', 'Service Revenue (4000)');
            $defaultVatAccount = FinanceAccount::query()->where('code', '2100')->first();

            $journalLines = [
                [
                    'account_id' => $arAccount->id,
                    'cost_center_id' => $locked->cost_center_id,
                    'description' => "Invoice {$locked->invoice_number}",
                    'debit' => (float) $locked->total,
                    'credit' => 0,
                ],
            ];

            // Aggregate revenue credits by account and tax credits by tax liability account.
            $revenueCredits = [];
            $taxCredits = [];

            foreach ($locked->items as $item) {
                $revAccountId = $item->account_id ? (int) $item->account_id : (int) $defaultRevenueAccount->id;
                $revenueCredits[$revAccountId] = round(($revenueCredits[$revAccountId] ?? 0) + (float) $item->line_subtotal, 2);

                if ((float) $item->line_tax > 0) {
                    $taxAccountId = $item->taxRate?->tax_account_id
                        ? (int) $item->taxRate->tax_account_id
                        : ($defaultVatAccount ? (int) $defaultVatAccount->id : (int) $defaultRevenueAccount->id);

                    $taxCredits[$taxAccountId] = round(($taxCredits[$taxAccountId] ?? 0) + (float) $item->line_tax, 2);
                }
            }

            foreach ($revenueCredits as $accountId => $amount) {
                if ($amount > 0) {
                    $journalLines[] = [
                        'account_id' => $accountId,
                        'cost_center_id' => $locked->cost_center_id,
                        'description' => "Revenue — {$locked->invoice_number}",
                        'debit' => 0,
                        'credit' => $amount,
                    ];
                }
            }

            foreach ($taxCredits as $accountId => $amount) {
                if ($amount > 0) {
                    $journalLines[] = [
                        'account_id' => $accountId,
                        'cost_center_id' => $locked->cost_center_id,
                        'description' => "Tax — {$locked->invoice_number}",
                        'debit' => 0,
                        'credit' => $amount,
                    ];
                }
            }

            $journal = $this->journals->post(
                entryDate: $locked->issue_date,
                description: "Customer Invoice {$locked->invoice_number}",
                lines: $journalLines,
                actor: $actor,
                referenceType: 'invoice',
                referenceId: (int) $locked->id,
                currency: $locked->currency,
            );

            $locked->update([
                'status' => InvoiceStatus::Sent->value,
                'sent_at' => now(),
                'journal_entry_id' => $journal->id,
            ]);

            $this->audit->record(
                'finance_invoice.sent',
                $locked,
                ['status' => InvoiceStatus::Draft->value],
                ['status' => InvoiceStatus::Sent->value, 'journal_entry_id' => $journal->id],
                null,
                $actor,
            );

            return $locked->fresh(['items', 'journalEntry.lines.account']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordPayment(FinanceInvoice $invoice, array $data, User $actor): FinancePayment
    {
        return DB::transaction(function () use ($invoice, $data, $actor): FinancePayment {
            $locked = FinanceInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->isDraft() || $locked->isVoid()) {
                throw ValidationException::withMessages([
                    'amount' => 'Payments can only be recorded against issued invoices.',
                ]);
            }

            if ($locked->isPaid() || (float) $locked->balance_due <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'This invoice is already fully paid.',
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
                    'withholding_reference' => 'A WHT certificate / receipt reference is required when withholding tax is deducted.',
                ]);
            }

            if ($settledAmount > round($balanceDue + 0.005, 2)) {
                throw ValidationException::withMessages([
                    'amount' => "Cash ({$amount}) + WHT ({$whtAmount}) = {$settledAmount} cannot exceed the remaining balance ({$balanceDue}).",
                ]);
            }

            $depositAccount = ! empty($data['deposit_account_id'])
                ? FinanceAccount::query()->findOrFail((int) $data['deposit_account_id'])
                : $this->requireAccountByCode('1000', 'Cash & Bank (1000)');

            $arAccount = $this->requireAccountByCode('1100', 'Accounts Receivable (1100)');

            if ((int) $depositAccount->id === (int) $arAccount->id) {
                throw ValidationException::withMessages([
                    'deposit_account_id' => 'Deposit account cannot be Accounts Receivable (1100). Choose a Cash or Bank account.',
                ]);
            }

            $paymentNumber = $this->ids->next('finance_payment');

            $journalLines = [];

            if ($amount > 0) {
                $journalLines[] = [
                    'account_id' => $depositAccount->id,
                    'cost_center_id' => $locked->cost_center_id,
                    'description' => "Receipt — {$locked->invoice_number}",
                    'debit' => $amount,
                    'credit' => 0,
                ];
            }

            if ($whtAmount > 0) {
                $whtReceivableAccount = $this->requireAccountByCode('1150', 'Withholding Tax Receivable (1150)');
                $journalLines[] = [
                    'account_id' => $whtReceivableAccount->id,
                    'cost_center_id' => $locked->cost_center_id,
                    'description' => "WHT Deducted ({$whtReference}) — {$locked->invoice_number}",
                    'debit' => $whtAmount,
                    'credit' => 0,
                ];
            }

            $journalLines[] = [
                'account_id' => $arAccount->id,
                'cost_center_id' => $locked->cost_center_id,
                'description' => "AR Settlement — {$locked->invoice_number}",
                'debit' => 0,
                'credit' => $settledAmount,
            ];

            $journal = $this->journals->post(
                entryDate: (string) $data['payment_date'],
                description: "Payment {$paymentNumber} for {$locked->invoice_number}",
                lines: $journalLines,
                actor: $actor,
                referenceType: 'payment',
                referenceId: (int) $locked->id,
                currency: $locked->currency,
            );

            $payment = FinancePayment::query()->create([
                'payment_number' => $paymentNumber,
                'invoice_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'withholding_amount' => $whtAmount,
                'currency' => $locked->currency,
                'payment_method' => $data['payment_method'],
                'reference' => isset($data['reference']) ? trim((string) $data['reference']) ?: null : null,
                'withholding_reference' => $whtReference,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'deposit_account_id' => $depositAccount->id,
                'journal_entry_id' => $journal->id,
                'recorded_by' => $actor->getKey(),
            ]);

            $newAmountPaid = round((float) $locked->amount_paid + $settledAmount, 2);
            $newBalanceDue = max(0, round((float) $locked->total - $newAmountPaid - (float) $locked->credited_total, 2));
            $newStatus = $newBalanceDue <= 0 ? InvoiceStatus::Paid : InvoiceStatus::PartiallyPaid;

            $locked->update([
                'amount_paid' => $newAmountPaid,
                'balance_due' => $newBalanceDue,
                'status' => $newStatus->value,
            ]);

            $this->audit->record(
                'finance_payment.recorded',
                $payment,
                null,
                [
                    'invoice_id' => $locked->id,
                    'invoice_number' => $locked->invoice_number,
                    'amount' => $amount,
                    'withholding_amount' => $whtAmount,
                    'withholding_reference' => $whtReference,
                    'settled_amount' => $settledAmount,
                    'new_balance_due' => $newBalanceDue,
                ],
                null,
                $actor,
            );

            return $payment->load(['depositAccount', 'journalEntry.lines.account']);
        });
    }

    /**
     * Issue a Credit Note against an open issued invoice, reducing AR and reversing revenue/tax.
     *
     * @param  array<string, mixed>  $data
     */
    public function issueCreditNote(FinanceInvoice $invoice, array $data, User $actor): FinanceCreditNote
    {
        return DB::transaction(function () use ($invoice, $data, $actor): FinanceCreditNote {
            $locked = FinanceInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->isDraft() || $locked->isVoid()) {
                throw ValidationException::withMessages([
                    'subtotal' => 'Credit notes can only be issued against active, issued invoices.',
                ]);
            }

            $balanceDue = round((float) $locked->balance_due, 2);
            if ($balanceDue <= 0) {
                throw ValidationException::withMessages([
                    'subtotal' => 'This invoice has no remaining balance to credit.',
                ]);
            }

            $subtotal = round((float) $data['subtotal'], 2);
            $taxTotal = round((float) ($data['tax_total'] ?? 0), 2);
            $total = round($subtotal + $taxTotal, 2);

            if ($total <= 0) {
                throw ValidationException::withMessages([
                    'subtotal' => 'Credit note total must be greater than zero.',
                ]);
            }

            if ($total > round($balanceDue + 0.005, 2)) {
                throw ValidationException::withMessages([
                    'subtotal' => "Credit note total ({$total}) cannot exceed the remaining invoice balance ({$balanceDue}).",
                ]);
            }

            $revenueAccount = ! empty($data['revenue_account_id'])
                ? FinanceAccount::query()->findOrFail((int) $data['revenue_account_id'])
                : $this->requireAccountByCode('4000', 'Service Revenue (4000)');

            $taxAccount = $taxTotal > 0
                ? (! empty($data['tax_account_id'])
                    ? FinanceAccount::query()->findOrFail((int) $data['tax_account_id'])
                    : $this->requireAccountByCode('2100', 'VAT Payable (2100)'))
                : null;

            $arAccount = $this->requireAccountByCode('1100', 'Accounts Receivable (1100)');
            $creditNoteNumber = $this->ids->next('finance_credit_note');

            $journalLines = [
                [
                    'account_id' => $revenueAccount->id,
                    'cost_center_id' => $locked->cost_center_id,
                    'description' => "Credit Note {$creditNoteNumber} — Revenue Adjustment",
                    'debit' => $subtotal,
                    'credit' => 0,
                ],
            ];

            if ($taxTotal > 0 && $taxAccount !== null) {
                $journalLines[] = [
                    'account_id' => $taxAccount->id,
                    'cost_center_id' => $locked->cost_center_id,
                    'description' => "Credit Note {$creditNoteNumber} — Tax Adjustment",
                    'debit' => $taxTotal,
                    'credit' => 0,
                ];
            }

            $journalLines[] = [
                'account_id' => $arAccount->id,
                'cost_center_id' => $locked->cost_center_id,
                'description' => "Credit Note {$creditNoteNumber} — AR Reduction ({$locked->invoice_number})",
                'debit' => 0,
                'credit' => $total,
            ];

            $journal = $this->journals->post(
                entryDate: (string) $data['issue_date'],
                description: "Credit Note {$creditNoteNumber} for {$locked->invoice_number}",
                lines: $journalLines,
                actor: $actor,
                referenceType: 'credit_note',
                referenceId: (int) $locked->id,
                currency: $locked->currency,
            );

            $creditNote = FinanceCreditNote::query()->create([
                'credit_note_number' => $creditNoteNumber,
                'invoice_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'issue_date' => $data['issue_date'],
                'currency' => $locked->currency,
                'subtotal' => $subtotal,
                'tax_total' => $taxTotal,
                'total' => $total,
                'reason' => trim((string) $data['reason']),
                'revenue_account_id' => $revenueAccount->id,
                'tax_account_id' => $taxAccount?->id,
                'journal_entry_id' => $journal->id,
                'created_by' => $actor->getKey(),
            ]);

            $newCreditedTotal = round((float) $locked->credited_total + $total, 2);
            $newBalanceDue = max(0, round((float) $locked->total - (float) $locked->amount_paid - $newCreditedTotal, 2));
            $newStatus = $newBalanceDue <= 0 ? InvoiceStatus::Paid : $locked->status;

            $locked->update([
                'credited_total' => $newCreditedTotal,
                'balance_due' => $newBalanceDue,
                'status' => $newStatus->value,
            ]);

            $this->audit->record(
                'finance_credit_note.issued',
                $creditNote,
                null,
                [
                    'invoice_id' => $locked->id,
                    'invoice_number' => $locked->invoice_number,
                    'subtotal' => $subtotal,
                    'tax_total' => $taxTotal,
                    'total' => $total,
                    'reason' => $creditNote->reason,
                    'new_balance_due' => $newBalanceDue,
                ],
                null,
                $actor,
            );

            return $creditNote->load(['journalEntry.lines.account', 'creator']);
        });
    }

    public function void(FinanceInvoice $invoice, string $reason, User $actor): FinanceInvoice
    {
        return DB::transaction(function () use ($invoice, $reason, $actor): FinanceInvoice {
            $locked = FinanceInvoice::query()->lockForUpdate()->with('journalEntry.lines')->findOrFail($invoice->id);

            if ($locked->isVoid()) {
                throw ValidationException::withMessages([
                    'invoice' => 'This invoice is already voided.',
                ]);
            }

            if ((float) $locked->amount_paid > 0 || (float) $locked->credited_total > 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'Invoices with recorded payments or credit notes cannot be voided.',
                ]);
            }

            $previousStatus = $locked->status->value;

            if ($locked->journalEntry !== null) {
                $this->journals->reverse(
                    original: $locked->journalEntry,
                    entryDate: now(),
                    description: "Reversal of voided invoice {$locked->invoice_number}",
                    actor: $actor,
                    referenceType: 'invoice_void',
                    referenceId: (int) $locked->id,
                );
            }

            $locked->update([
                'status' => InvoiceStatus::Void->value,
                'balance_due' => 0,
                'voided_at' => now(),
                'void_reason' => trim($reason),
            ]);

            FinanceBilledTimeEntry::query()->where('invoice_id', $locked->id)->delete();

            $this->audit->record(
                'finance_invoice.voided',
                $locked,
                ['status' => $previousStatus],
                ['status' => InvoiceStatus::Void->value, 'void_reason' => trim($reason)],
                null,
                $actor,
            );

            return $locked->fresh();
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array{0: list<array<string, mixed>>, 1: float, 2: float, 3: float}
     */
    private function prepareItems(array $rawItems): array
    {
        $taxIds = collect($rawItems)->pluck('tax_rate_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();
        $taxRates = $taxIds === []
            ? collect()
            : FinanceTaxRate::query()->whereIn('id', $taxIds)->get()->keyBy('id');

        $prepared = [];
        $subtotal = 0.0;
        $taxTotal = 0.0;

        foreach ($rawItems as $row) {
            $quantity = round((float) ($row['quantity'] ?? 1), 3);
            $unitPrice = round((float) ($row['unit_price'] ?? 0), 2);
            $discountAmount = round(max(0, (float) ($row['discount_amount'] ?? 0)), 2);
            $taxRateId = ! empty($row['tax_rate_id']) ? (int) $row['tax_rate_id'] : null;
            /** @var FinanceTaxRate|null $taxRate */
            $taxRate = $taxRateId ? $taxRates->get($taxRateId) : null;
            $ratePercent = $taxRate ? (float) $taxRate->rate : 0.0;

            $gross = round(max(0, ($quantity * $unitPrice) - $discountAmount), 2);

            if ($taxRate !== null && $taxRate->is_inclusive && $ratePercent > 0) {
                $lineSubtotal = round($gross / (1 + ($ratePercent / 100)), 2);
                $lineTax = round($gross - $lineSubtotal, 2);
                $lineTotal = $gross;
            } else {
                $lineSubtotal = $gross;
                $lineTax = round($lineSubtotal * ($ratePercent / 100), 2);
                $lineTotal = round($lineSubtotal + $lineTax, 2);
            }

            $subtotal = round($subtotal + $lineSubtotal, 2);
            $taxTotal = round($taxTotal + $lineTax, 2);

            $prepared[] = [
                'product_id' => ! empty($row['product_id']) ? (int) $row['product_id'] : null,
                'description' => trim((string) $row['description']),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount_amount' => $discountAmount,
                'tax_rate_id' => $taxRate?->id,
                'tax_rate_snapshot' => $ratePercent,
                'account_id' => ! empty($row['account_id']) ? (int) $row['account_id'] : null,
                'line_subtotal' => $lineSubtotal,
                'line_tax' => $lineTax,
                'line_total' => $lineTotal,
            ];
        }

        return [$prepared, $subtotal, $taxTotal, round($subtotal + $taxTotal, 2)];
    }

    private function requireAccountByCode(string $code, string $label): FinanceAccount
    {
        $account = FinanceAccount::query()->where('code', $code)->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'invoice' => "Required system account {$label} is missing. Run FinanceFoundationSeeder or create account {$code}.",
            ]);
        }

        return $account;
    }
}
