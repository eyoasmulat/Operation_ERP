<?php

namespace App\Services\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\ExpenseStatus;
use App\Enums\Finance\InvoiceStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceExpense;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalEntry;
use App\Models\FinanceJournalLine;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class FinanceReportService
{
    /**
     * Build a Trial Balance across all accounts with posted journal activity.
     *
     * @return array{
     *     rows: list<array{
     *         account_id: int,
     *         code: string,
     *         name: string,
     *         type: string,
     *         type_label: string,
     *         total_debit: float,
     *         total_credit: float,
     *         debit_balance: float,
     *         credit_balance: float,
     *         net_balance: float,
     *     }>,
     *     total_debit: float,
     *     total_credit: float,
     *     total_debit_balance: float,
     *     total_credit_balance: float,
     *     is_balanced: bool,
     * }
     */
    public function trialBalance(?int $fiscalPeriodId = null, ?string $fromDate = null, ?string $toDate = null): array
    {
        $aggregates = FinanceJournalLine::query()
            ->select([
                'finance_journal_lines.account_id',
                DB::raw('SUM(finance_journal_lines.debit) as total_debit'),
                DB::raw('SUM(finance_journal_lines.credit) as total_credit'),
            ])
            ->join('finance_journal_entries', 'finance_journal_entries.id', '=', 'finance_journal_lines.journal_entry_id')
            ->where('finance_journal_entries.status', 'posted')
            ->when($fiscalPeriodId !== null, fn ($q) => $q->where('finance_journal_entries.fiscal_period_id', $fiscalPeriodId))
            ->when($fromDate !== null && $fromDate !== '', fn ($q) => $q->whereDate('finance_journal_entries.entry_date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn ($q) => $q->whereDate('finance_journal_entries.entry_date', '<=', $toDate))
            ->groupBy('finance_journal_lines.account_id')
            ->get()
            ->keyBy('account_id');

        $accounts = FinanceAccount::query()
            ->whereIn('id', $aggregates->keys())
            ->orderBy('code')
            ->get();

        $rows = [];
        $grandDebit = 0.0;
        $grandCredit = 0.0;
        $grandDebitBalance = 0.0;
        $grandCreditBalance = 0.0;

        foreach ($accounts as $account) {
            $agg = $aggregates->get($account->id);
            $debit = round((float) ($agg->total_debit ?? 0), 2);
            $credit = round((float) ($agg->total_credit ?? 0), 2);

            if ($debit === 0.0 && $credit === 0.0) {
                continue;
            }

            $diff = round($debit - $credit, 2);
            $debitBalance = $diff > 0 ? $diff : 0.0;
            $creditBalance = $diff < 0 ? abs($diff) : 0.0;

            $isDebitNormal = in_array($account->type, [AccountType::Asset, AccountType::Expense], true);
            $netBalance = $isDebitNormal ? $diff : round($credit - $debit, 2);

            $grandDebit = round($grandDebit + $debit, 2);
            $grandCredit = round($grandCredit + $credit, 2);
            $grandDebitBalance = round($grandDebitBalance + $debitBalance, 2);
            $grandCreditBalance = round($grandCreditBalance + $creditBalance, 2);

            $rows[] = [
                'account_id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type->value,
                'type_label' => $account->type->label(),
                'total_debit' => $debit,
                'total_credit' => $credit,
                'debit_balance' => $debitBalance,
                'credit_balance' => $creditBalance,
                'net_balance' => $netBalance,
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => $grandDebit,
            'total_credit' => $grandCredit,
            'total_debit_balance' => $grandDebitBalance,
            'total_credit_balance' => $grandCreditBalance,
            'is_balanced' => abs($grandDebit - $grandCredit) < 0.01,
        ];
    }

    /**
     * Build an Accounts Receivable (AR) aging breakdown by customer and overdue bucket.
     *
     * @return array{
     *     as_of: string,
     *     totals: array{
     *         open_invoice_count: int,
     *         current: float,
     *         days_1_30: float,
     *         days_31_60: float,
     *         days_61_90: float,
     *         days_90_plus: float,
     *         total_outstanding: float,
     *     },
     *     customers: list<array{
     *         customer_id: int,
     *         customer_name: string,
     *         invoice_count: int,
     *         current: float,
     *         days_1_30: float,
     *         days_31_60: float,
     *         days_61_90: float,
     *         days_90_plus: float,
     *         total_outstanding: float,
     *     }>,
     * }
     */
    public function arAging(?CarbonInterface $asOf = null): array
    {
        $referenceDate = ($asOf ?? now())->startOfDay();

        $openInvoices = FinanceInvoice::query()
            ->with(['customer.organization:id,name', 'customer.contact:id,first_name,last_name'])
            ->whereIn('status', [
                InvoiceStatus::Sent->value,
                InvoiceStatus::PartiallyPaid->value,
                InvoiceStatus::Overdue->value,
            ])
            ->where('balance_due', '>', 0)
            ->get();

        $totals = [
            'open_invoice_count' => $openInvoices->count(),
            'current' => 0.0,
            'days_1_30' => 0.0,
            'days_31_60' => 0.0,
            'days_61_90' => 0.0,
            'days_90_plus' => 0.0,
            'total_outstanding' => 0.0,
        ];

        $byCustomer = [];

        foreach ($openInvoices as $invoice) {
            $balance = round((float) $invoice->balance_due, 2);
            $dueDate = $invoice->due_date?->copy()->startOfDay() ?? $referenceDate;
            $daysOverdue = (int) $dueDate->diffInDays($referenceDate, false);

            $bucket = match (true) {
                $daysOverdue <= 0 => 'current',
                $daysOverdue <= 30 => 'days_1_30',
                $daysOverdue <= 60 => 'days_31_60',
                $daysOverdue <= 90 => 'days_61_90',
                default => 'days_90_plus',
            };

            $totals[$bucket] = round($totals[$bucket] + $balance, 2);
            $totals['total_outstanding'] = round($totals['total_outstanding'] + $balance, 2);

            $customerId = (int) $invoice->customer_id;
            if (! isset($byCustomer[$customerId])) {
                $customerName = $invoice->customer?->organization?->name
                    ?? $invoice->customer?->contact?->fullName()
                    ?? ('Customer #'.$customerId);

                $byCustomer[$customerId] = [
                    'customer_id' => $customerId,
                    'customer_name' => $customerName,
                    'invoice_count' => 0,
                    'current' => 0.0,
                    'days_1_30' => 0.0,
                    'days_31_60' => 0.0,
                    'days_61_90' => 0.0,
                    'days_90_plus' => 0.0,
                    'total_outstanding' => 0.0,
                ];
            }

            $byCustomer[$customerId]['invoice_count']++;
            $byCustomer[$customerId][$bucket] = round($byCustomer[$customerId][$bucket] + $balance, 2);
            $byCustomer[$customerId]['total_outstanding'] = round($byCustomer[$customerId]['total_outstanding'] + $balance, 2);
        }

        $customers = array_values($byCustomer);
        usort($customers, fn (array $a, array $b): int => $b['total_outstanding'] <=> $a['total_outstanding']);

        return [
            'as_of' => $referenceDate->toDateString(),
            'totals' => $totals,
            'customers' => $customers,
        ];
    }

    /**
     * High-level ledger and finance KPI summary.
     *
     * @return array{
     *     posted_entries_count: int,
     *     total_debits: float,
     *     total_credits: float,
     *     is_balanced: bool,
     *     open_ar_total: float,
     *     pending_expenses_total: float,
     * }
     */
    public function ledgerSummary(?int $fiscalPeriodId = null, ?string $fromDate = null, ?string $toDate = null): array
    {
        $entryQuery = FinanceJournalEntry::query()
            ->where('status', 'posted')
            ->when($fiscalPeriodId !== null, fn ($q) => $q->where('fiscal_period_id', $fiscalPeriodId))
            ->when($fromDate !== null && $fromDate !== '', fn ($q) => $q->whereDate('entry_date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn ($q) => $q->whereDate('entry_date', '<=', $toDate));

        $count = (clone $entryQuery)->count();
        $totalDebits = round((float) (clone $entryQuery)->sum('total_debit'), 2);
        $totalCredits = round((float) (clone $entryQuery)->sum('total_credit'), 2);

        $openAr = round((float) FinanceInvoice::query()
            ->whereIn('status', [
                InvoiceStatus::Sent->value,
                InvoiceStatus::PartiallyPaid->value,
                InvoiceStatus::Overdue->value,
            ])
            ->sum('balance_due'), 2);

        $pendingExpenses = round((float) FinanceExpense::query()
            ->whereIn('status', [
                ExpenseStatus::Submitted->value,
                ExpenseStatus::Approved->value,
            ])
            ->sum('amount'), 2);

        return [
            'posted_entries_count' => $count,
            'total_debits' => $totalDebits,
            'total_credits' => $totalCredits,
            'is_balanced' => abs($totalDebits - $totalCredits) < 0.01,
            'open_ar_total' => $openAr,
            'pending_expenses_total' => $pendingExpenses,
        ];
    }
}
