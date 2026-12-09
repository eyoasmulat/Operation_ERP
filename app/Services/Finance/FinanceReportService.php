<?php

namespace App\Services\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\BillStatus;
use App\Enums\Finance\ExpenseStatus;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Enums\Finance\InvoiceStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceBankAccount;
use App\Models\FinanceBankReconciliation;
use App\Models\FinanceBill;
use App\Models\FinanceBillPayment;
use App\Models\FinanceCostCenter;
use App\Models\FinanceCostCenterBudget;
use App\Models\FinanceCreditNote;
use App\Models\FinanceExpense;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalEntry;
use App\Models\FinanceJournalLine;
use App\Models\FinancePayment;
use App\Support\EthiopianCalendar;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class FinanceReportService
{
    public function __construct(
        private readonly FinanceSystemAccounts $accounts,
    ) {}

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
    public function trialBalance(?int $fiscalPeriodId = null, ?string $fromDate = null, ?string $toDate = null, ?int $fiscalYearId = null): array
    {
        $yearPeriodIds = $fiscalYearId !== null
            ? FinanceFiscalPeriod::query()->where('fiscal_year_id', $fiscalYearId)->pluck('id')->all()
            : null;

        $aggregates = FinanceJournalLine::query()
            ->select([
                'finance_journal_lines.account_id',
                DB::raw('SUM(finance_journal_lines.debit) as total_debit'),
                DB::raw('SUM(finance_journal_lines.credit) as total_credit'),
            ])
            ->join('finance_journal_entries', 'finance_journal_entries.id', '=', 'finance_journal_lines.journal_entry_id')
            ->where('finance_journal_entries.status', 'posted')
            ->when($fiscalPeriodId !== null, fn ($q) => $q->where('finance_journal_entries.fiscal_period_id', $fiscalPeriodId))
            ->when($fiscalPeriodId === null && $yearPeriodIds !== null, fn ($q) => $q->whereIn('finance_journal_entries.fiscal_period_id', $yearPeriodIds))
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
     * Build an Accounts Payable (AP) aging breakdown by vendor and overdue bucket.
     *
     * @return array{
     *     as_of: string,
     *     totals: array{
     *         open_bill_count: int,
     *         current: float,
     *         days_1_30: float,
     *         days_31_60: float,
     *         days_61_90: float,
     *         days_90_plus: float,
     *         total_outstanding: float,
     *     },
     *     vendors: list<array{
     *         vendor_id: int,
     *         vendor_name: string,
     *         bill_count: int,
     *         current: float,
     *         days_1_30: float,
     *         days_31_60: float,
     *         days_61_90: float,
     *         days_90_plus: float,
     *         total_outstanding: float,
     *     }>,
     * }
     */
    public function apAging(?CarbonInterface $asOf = null): array
    {
        $referenceDate = ($asOf ?? now())->startOfDay();

        $openBills = FinanceBill::query()
            ->with('vendor:id,vendor_number,name')
            ->whereIn('status', [
                BillStatus::Posted->value,
                BillStatus::PartiallyPaid->value,
                BillStatus::Overdue->value,
            ])
            ->where('balance_due', '>', 0)
            ->get();

        $totals = [
            'open_bill_count' => $openBills->count(),
            'current' => 0.0,
            'days_1_30' => 0.0,
            'days_31_60' => 0.0,
            'days_61_90' => 0.0,
            'days_90_plus' => 0.0,
            'total_outstanding' => 0.0,
        ];

        $byVendor = [];

        foreach ($openBills as $bill) {
            $balance = round((float) $bill->balance_due, 2);
            $dueDate = $bill->due_date?->copy()->startOfDay() ?? $referenceDate;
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

            $vendorId = (int) $bill->vendor_id;
            if (! isset($byVendor[$vendorId])) {
                $byVendor[$vendorId] = [
                    'vendor_id' => $vendorId,
                    'vendor_name' => $bill->vendor?->name ?? ('Vendor #'.$vendorId),
                    'bill_count' => 0,
                    'current' => 0.0,
                    'days_1_30' => 0.0,
                    'days_31_60' => 0.0,
                    'days_61_90' => 0.0,
                    'days_90_plus' => 0.0,
                    'total_outstanding' => 0.0,
                ];
            }

            $byVendor[$vendorId]['bill_count']++;
            $byVendor[$vendorId][$bucket] = round($byVendor[$vendorId][$bucket] + $balance, 2);
            $byVendor[$vendorId]['total_outstanding'] = round($byVendor[$vendorId]['total_outstanding'] + $balance, 2);
        }

        $vendors = array_values($byVendor);
        usort($vendors, fn (array $a, array $b): int => $b['total_outstanding'] <=> $a['total_outstanding']);

        return [
            'as_of' => $referenceDate->toDateString(),
            'totals' => $totals,
            'vendors' => $vendors,
        ];
    }

    /**
     * Compare each active Cost Center's annual budget against posted expense & revenue journal lines.
     *
     * @return array{
     *     rows: list<array{
     *         cost_center_id: int,
     *         code: string,
     *         name: string,
     *         scope_label: ?string,
     *         manager_name: ?string,
     *         currency: string,
     *         annual_budget: ?float,
     *         actual_expense: float,
     *         actual_revenue: float,
     *         remaining_budget: ?float,
     *         utilization_pct: ?float,
     *         status: string,
     *     }>,
     *     total_budget: float,
     *     total_expense: float,
     *     total_revenue: float,
     *     over_budget_count: int,
     * }
     */
    public function budgetVsActual(?int $fiscalPeriodId = null, ?string $fromDate = null, ?string $toDate = null, ?int $fiscalYearId = null, string $budgetScope = 'year'): array
    {
        $costCenters = FinanceCostCenter::query()
            ->active()
            ->with(['organizationalUnit:id,name', 'project:id,project_number,name', 'manager:id,name'])
            ->orderBy('code')
            ->get();

        $effectiveYearId = $fiscalYearId;
        $effectivePeriodId = $fiscalPeriodId;
        $hasAnyFiscalStructure = true;

        if ($effectivePeriodId !== null && $effectiveYearId === null) {
            $selectedPeriod = FinanceFiscalPeriod::query()->find($effectivePeriodId);
            if ($selectedPeriod?->fiscal_year_id !== null) {
                $effectiveYearId = (int) $selectedPeriod->fiscal_year_id;
            }
        }

        if ($effectiveYearId === null && $effectivePeriodId === null) {
            $today = now()->toDateString();
            $currentYear = FinanceFiscalYear::query()
                ->where('status', FiscalPeriodStatus::Open->value)
                ->whereDate('starts_on', '<=', $today)
                ->whereDate('ends_on', '>=', $today)
                ->orderByDesc('starts_on')
                ->first()
                ?? FinanceFiscalYear::query()
                    ->where('status', FiscalPeriodStatus::Open->value)
                    ->orderByDesc('starts_on')
                    ->first();

            if ($currentYear !== null) {
                $effectiveYearId = $currentYear->id;
            } else {
                $currentPeriod = FinanceFiscalPeriod::query()
                    ->where('status', FiscalPeriodStatus::Open->value)
                    ->whereDate('starts_on', '<=', $today)
                    ->whereDate('ends_on', '>=', $today)
                    ->orderByDesc('starts_on')
                    ->first()
                    ?? FinanceFiscalPeriod::query()
                        ->where('status', FiscalPeriodStatus::Open->value)
                        ->orderByDesc('starts_on')
                        ->first();

                if ($currentPeriod !== null) {
                    $effectivePeriodId = $currentPeriod->id;
                } else {
                    $hasAnyFiscalStructure = FinanceFiscalYear::query()->exists()
                        || FinanceFiscalPeriod::query()->exists();
                }
            }
        }

        $budgetScope = $budgetScope === 'period' ? 'period' : 'year';
        $budgetService = app(FinanceBudgetService::class);

        if ($budgetScope === 'period') {
            $windowStart = $fromDate ?: null;
            $windowEnd = $toDate ?: null;

            if ($fiscalPeriodId !== null) {
                $selectedPeriodForWindow = FinanceFiscalPeriod::query()->find($fiscalPeriodId);
                if ($selectedPeriodForWindow !== null) {
                    $windowStart = $selectedPeriodForWindow->starts_on->toDateString();
                    $windowEnd = $selectedPeriodForWindow->ends_on->toDateString();
                }
            }

            if ($windowStart === null && $windowEnd === null) {
                $todayIso = now()->toDateString();
                $windowStart = $todayIso;
                $windowEnd = $todayIso;
            }

            $postedBatchBudgets = $budgetService->postedTotalsByCostCenter(
                fiscalYearId: null,
                startsOn: $windowStart ?? $windowEnd,
                endsOn: $windowEnd ?? $windowStart,
            );
        } else {
            $postedBatchBudgets = $budgetService->postedTotalsByCostCenter(
                fiscalYearId: $effectiveYearId,
                startsOn: $fromDate ?: null,
                endsOn: $toDate ?: null,
            );
        }

        $periodBudgets = $effectiveYearId !== null
            ? FinanceCostCenterBudget::query()
                ->where('fiscal_year_id', $effectiveYearId)
                ->get()
                ->keyBy('cost_center_id')
            : ($effectivePeriodId !== null
                ? FinanceCostCenterBudget::query()
                    ->where('fiscal_period_id', $effectivePeriodId)
                    ->get()
                    ->keyBy('cost_center_id')
                : collect());

        $yearPeriodIds = ($fiscalPeriodId === null && $fiscalYearId !== null)
            ? FinanceFiscalPeriod::query()->where('fiscal_year_id', $fiscalYearId)->pluck('id')->all()
            : null;

        $aggregates = FinanceJournalLine::query()
            ->select([
                'finance_journal_lines.cost_center_id',
                'finance_accounts.type as account_type',
                DB::raw('SUM(finance_journal_lines.debit) as total_debit'),
                DB::raw('SUM(finance_journal_lines.credit) as total_credit'),
            ])
            ->join('finance_journal_entries', 'finance_journal_entries.id', '=', 'finance_journal_lines.journal_entry_id')
            ->join('finance_accounts', 'finance_accounts.id', '=', 'finance_journal_lines.account_id')
            ->where('finance_journal_entries.status', 'posted')
            ->whereNotNull('finance_journal_lines.cost_center_id')
            ->whereIn('finance_accounts.type', [AccountType::Expense->value, AccountType::Revenue->value])
            ->when($fiscalPeriodId !== null, fn ($q) => $q->where('finance_journal_entries.fiscal_period_id', $fiscalPeriodId))
            ->when($yearPeriodIds !== null, fn ($q) => $q->whereIn('finance_journal_entries.fiscal_period_id', $yearPeriodIds))
            ->when($fromDate !== null && $fromDate !== '', fn ($q) => $q->whereDate('finance_journal_entries.entry_date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn ($q) => $q->whereDate('finance_journal_entries.entry_date', '<=', $toDate))
            ->groupBy('finance_journal_lines.cost_center_id', 'finance_accounts.type')
            ->get();

        $expenseByCc = [];
        $revenueByCc = [];

        foreach ($aggregates as $agg) {
            $ccId = (int) $agg->cost_center_id;
            $debit = round((float) $agg->total_debit, 2);
            $credit = round((float) $agg->total_credit, 2);

            if ($agg->account_type === AccountType::Expense->value) {
                $expenseByCc[$ccId] = round($debit - $credit, 2);
            } elseif ($agg->account_type === AccountType::Revenue->value) {
                $revenueByCc[$ccId] = round($credit - $debit, 2);
            }
        }

        $rows = [];
        $totalBudget = 0.0;
        $totalExpense = 0.0;
        $totalRevenue = 0.0;
        $overBudgetCount = 0;

        foreach ($costCenters as $cc) {
            /** @var FinanceCostCenterBudget|null $periodBudget */
            $periodBudget = $periodBudgets->get($cc->id);
            $postedBatchTotal = $postedBatchBudgets[$cc->id] ?? null;
            $rawBudget = $postedBatchTotal !== null
                ? $postedBatchTotal
                : (($effectiveYearId !== null || $effectivePeriodId !== null)
                    ? $periodBudget?->budget_amount
                    : ($hasAnyFiscalStructure ? null : $cc->annual_budget));
            $budget = $rawBudget !== null ? round((float) $rawBudget, 2) : null;
            $actualExpense = $expenseByCc[$cc->id] ?? 0.0;
            $actualRevenue = $revenueByCc[$cc->id] ?? 0.0;

            $remaining = $budget !== null ? round($budget - $actualExpense, 2) : null;
            $utilization = ($budget !== null && $budget > 0) ? round(($actualExpense / $budget) * 100, 1) : null;

            $status = match (true) {
                $budget === null || $budget <= 0 => 'no_budget',
                $actualExpense > $budget => 'over_budget',
                $utilization >= 80 => 'near_limit',
                default => 'on_track',
            };

            if ($status === 'over_budget') {
                $overBudgetCount++;
            }

            if ($budget !== null) {
                $totalBudget = round($totalBudget + $budget, 2);
            }
            $totalExpense = round($totalExpense + $actualExpense, 2);
            $totalRevenue = round($totalRevenue + $actualRevenue, 2);

            $scopeParts = array_filter([
                $cc->organizationalUnit?->name,
                $cc->project?->name,
            ]);

            $rows[] = [
                'cost_center_id' => $cc->id,
                'code' => $cc->code,
                'name' => $cc->name,
                'scope_label' => $scopeParts !== [] ? implode(' · ', $scopeParts) : null,
                'manager_name' => $cc->manager?->name,
                'currency' => $cc->currency ?: 'ETB',
                'annual_budget' => $budget,
                'actual_expense' => $actualExpense,
                'actual_revenue' => $actualRevenue,
                'remaining_budget' => $remaining,
                'utilization_pct' => $utilization,
                'status' => $status,
            ];
        }

        return [
            'rows' => $rows,
            'total_budget' => $totalBudget,
            'total_expense' => $totalExpense,
            'total_revenue' => $totalRevenue,
            'over_budget_count' => $overBudgetCount,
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
    public function ledgerSummary(?int $fiscalPeriodId = null, ?string $fromDate = null, ?string $toDate = null, ?int $fiscalYearId = null): array
    {
        $yearPeriodIds = ($fiscalPeriodId === null && $fiscalYearId !== null)
            ? FinanceFiscalPeriod::query()->where('fiscal_year_id', $fiscalYearId)->pluck('id')->all()
            : null;

        $entryQuery = FinanceJournalEntry::query()
            ->where('status', 'posted')
            ->when($fiscalPeriodId !== null, fn ($q) => $q->where('fiscal_period_id', $fiscalPeriodId))
            ->when($yearPeriodIds !== null, fn ($q) => $q->whereIn('fiscal_period_id', $yearPeriodIds))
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

    /**
     * Build the pre-close readiness checklist and financial snapshot for a fiscal period.
     *
     * @return array{
     *     period: array{
     *         id: int,
     *         name: string,
     *         starts_on: string,
     *         ends_on: string,
     *         starts_on_ec: string,
     *         ends_on_ec: string,
     *         is_closed: bool,
     *     },
     *     can_close: bool,
     *     blocking_reason: ?string,
     *     warnings_count: int,
     *     snapshot: array{
     *         posted_journals_count: int,
     *         total_revenue: float,
     *         total_expenses: float,
     *         net_profit: float,
     *     },
     *     draft_invoices: array{
     *         count: int,
     *         total: float,
     *         items: list<array{id: int, number: string, date: string, total: float, currency: string}>,
     *     },
     *     draft_bills: array{
     *         count: int,
     *         total: float,
     *         items: list<array{id: int, number: string, date: string, total: float, currency: string}>,
     *     },
     *     pending_expenses: array{
     *         count: int,
     *         total: float,
     *         items: list<array{id: int, number: string, title: string, status: string, date: string, total: float, currency: string}>,
     *     },
     *     bank_reconciliations: array{
     *         total_accounts: int,
     *         reconciled_count: int,
     *         unreconciled_count: int,
     *         accounts: list<array{
     *             id: int,
     *             name: string,
     *             bank_name: string,
     *             account_number: ?string,
     *             currency: string,
     *             is_reconciled: bool,
     *             latest_statement_date: ?string,
     *         }>,
     *     },
     * }
     */
    public function periodCloseReadiness(FinanceFiscalPeriod $period): array
    {
        $startDate = $period->starts_on->toDateString();
        $endDate = $period->ends_on->toDateString();

        // 1. Draft Customer Invoices dated within the period
        $draftInvoicesQuery = FinanceInvoice::query()
            ->where('status', InvoiceStatus::Draft->value)
            ->whereDate('issue_date', '>=', $startDate)
            ->whereDate('issue_date', '<=', $endDate);

        $draftInvoicesCount = (clone $draftInvoicesQuery)->count();
        $draftInvoicesTotal = round((float) (clone $draftInvoicesQuery)->sum('total'), 2);
        $draftInvoiceItems = (clone $draftInvoicesQuery)
            ->orderBy('issue_date')
            ->limit(10)
            ->get(['id', 'invoice_number', 'issue_date', 'total', 'currency'])
            ->map(fn (FinanceInvoice $inv): array => [
                'id' => $inv->id,
                'number' => $inv->invoice_number,
                'date' => $inv->issue_date?->toDateString() ?? $startDate,
                'total' => round((float) $inv->total, 2),
                'currency' => $inv->currency ?? 'ETB',
            ])
            ->all();

        // 2. Draft Vendor Bills dated within the period
        $draftBillsQuery = FinanceBill::query()
            ->where('status', BillStatus::Draft->value)
            ->whereDate('bill_date', '>=', $startDate)
            ->whereDate('bill_date', '<=', $endDate);

        $draftBillsCount = (clone $draftBillsQuery)->count();
        $draftBillsTotal = round((float) (clone $draftBillsQuery)->sum('total'), 2);
        $draftBillItems = (clone $draftBillsQuery)
            ->orderBy('bill_date')
            ->limit(10)
            ->get(['id', 'bill_number', 'bill_date', 'total', 'currency'])
            ->map(fn (FinanceBill $bill): array => [
                'id' => $bill->id,
                'number' => $bill->bill_number,
                'date' => $bill->bill_date?->toDateString() ?? $startDate,
                'total' => round((float) $bill->total, 2),
                'currency' => $bill->currency ?? 'ETB',
            ])
            ->all();

        // 3. Pending (submitted / approved, not yet paid) Employee Expenses dated within the period
        $pendingExpensesQuery = FinanceExpense::query()
            ->whereIn('status', [
                ExpenseStatus::Submitted->value,
                ExpenseStatus::Approved->value,
            ])
            ->whereDate('expense_date', '>=', $startDate)
            ->whereDate('expense_date', '<=', $endDate);

        $pendingExpensesCount = (clone $pendingExpensesQuery)->count();
        $pendingExpensesTotal = round((float) (clone $pendingExpensesQuery)->sum('amount'), 2);
        $pendingExpenseItems = (clone $pendingExpensesQuery)
            ->orderBy('expense_date')
            ->limit(10)
            ->get(['id', 'expense_number', 'title', 'status', 'expense_date', 'amount', 'currency'])
            ->map(fn (FinanceExpense $exp): array => [
                'id' => $exp->id,
                'number' => $exp->expense_number,
                'title' => $exp->title,
                'status' => $exp->status->value,
                'date' => $exp->expense_date?->toDateString() ?? $startDate,
                'total' => round((float) $exp->amount, 2),
                'currency' => $exp->currency ?? 'ETB',
            ])
            ->all();

        // 4. Bank Reconciliation Status for all active bank accounts
        $activeBankAccounts = FinanceBankAccount::query()
            ->active()
            ->orderBy('bank_name')
            ->orderBy('name')
            ->get(['id', 'name', 'bank_name', 'account_number', 'currency']);

        $latestCompletedByBank = FinanceBankReconciliation::query()
            ->select('bank_account_id', DB::raw('MAX(statement_date) as latest_statement_date'))
            ->where('status', FinanceBankReconciliation::STATUS_COMPLETED)
            ->whereIn('bank_account_id', $activeBankAccounts->pluck('id'))
            ->groupBy('bank_account_id')
            ->pluck('latest_statement_date', 'bank_account_id');

        $reconciledCount = 0;
        $bankAccountRows = [];
        foreach ($activeBankAccounts as $bankAccount) {
            $latestRaw = $latestCompletedByBank->get($bankAccount->id);
            $latestDate = $latestRaw !== null ? substr((string) $latestRaw, 0, 10) : null;
            $isReconciled = $latestDate !== null && $latestDate >= $endDate;

            if ($isReconciled) {
                $reconciledCount++;
            }

            $bankAccountRows[] = [
                'id' => $bankAccount->id,
                'name' => $bankAccount->name,
                'bank_name' => $bankAccount->bank_name,
                'account_number' => $bankAccount->account_number,
                'currency' => $bankAccount->currency ?? 'ETB',
                'is_reconciled' => $isReconciled,
                'latest_statement_date' => $latestDate,
            ];
        }

        $unreconciledCount = count($bankAccountRows) - $reconciledCount;

        // 5. Financial Snapshot from posted journal lines in this fiscal period
        $postedJournalsCount = FinanceJournalEntry::query()
            ->where('status', 'posted')
            ->where('fiscal_period_id', $period->id)
            ->count();

        $typeTotals = FinanceJournalLine::query()
            ->select([
                'finance_accounts.type',
                DB::raw('SUM(finance_journal_lines.debit) as total_debit'),
                DB::raw('SUM(finance_journal_lines.credit) as total_credit'),
            ])
            ->join('finance_journal_entries', 'finance_journal_entries.id', '=', 'finance_journal_lines.journal_entry_id')
            ->join('finance_accounts', 'finance_accounts.id', '=', 'finance_journal_lines.account_id')
            ->where('finance_journal_entries.status', 'posted')
            ->where('finance_journal_entries.fiscal_period_id', $period->id)
            ->whereIn('finance_accounts.type', [AccountType::Revenue->value, AccountType::Expense->value])
            ->groupBy('finance_accounts.type')
            ->get()
            ->keyBy('type');

        $revAgg = $typeTotals->get(AccountType::Revenue->value);
        $expAgg = $typeTotals->get(AccountType::Expense->value);

        $totalRevenue = round((float) ($revAgg->total_credit ?? 0) - (float) ($revAgg->total_debit ?? 0), 2);
        $totalExpenses = round((float) ($expAgg->total_debit ?? 0) - (float) ($expAgg->total_credit ?? 0), 2);
        $netProfit = round($totalRevenue - $totalExpenses, 2);

        // 6. Close Eligibility & Blocking Reason (mirrors FinanceConfigurationService::closeFiscalPeriod)
        $canClose = true;
        $blockingReason = null;

        if ($period->isClosed()) {
            $canClose = false;
            $blockingReason = 'This fiscal period is already closed.';
        } elseif ($period->ends_on->gt(now()->startOfDay())) {
            $canClose = false;
            $blockingReason = "Cannot close \"{$period->name}\" before its end date ({$endDate}).";
        } else {
            $hasEarlierOpen = FinanceFiscalPeriod::query()
                ->where('status', FiscalPeriodStatus::Open->value)
                ->whereDate('ends_on', '<', $startDate)
                ->exists();

            if ($hasEarlierOpen) {
                $canClose = false;
                $blockingReason = 'Close earlier open fiscal periods before closing this period.';
            }
        }

        $warningsCount = $draftInvoicesCount + $draftBillsCount + $pendingExpensesCount + $unreconciledCount;

        return [
            'period' => [
                'id' => $period->id,
                'name' => $period->name,
                'starts_on' => $startDate,
                'ends_on' => $endDate,
                'starts_on_ec' => EthiopianCalendar::format($period->starts_on),
                'ends_on_ec' => EthiopianCalendar::format($period->ends_on),
                'is_closed' => $period->isClosed(),
            ],
            'can_close' => $canClose,
            'blocking_reason' => $blockingReason,
            'warnings_count' => $warningsCount,
            'snapshot' => [
                'posted_journals_count' => $postedJournalsCount,
                'total_revenue' => $totalRevenue,
                'total_expenses' => $totalExpenses,
                'net_profit' => $netProfit,
            ],
            'draft_invoices' => [
                'count' => $draftInvoicesCount,
                'total' => $draftInvoicesTotal,
                'items' => $draftInvoiceItems,
            ],
            'draft_bills' => [
                'count' => $draftBillsCount,
                'total' => $draftBillsTotal,
                'items' => $draftBillItems,
            ],
            'pending_expenses' => [
                'count' => $pendingExpensesCount,
                'total' => $pendingExpensesTotal,
                'items' => $pendingExpenseItems,
            ],
            'bank_reconciliations' => [
                'total_accounts' => count($bankAccountRows),
                'reconciled_count' => $reconciledCount,
                'unreconciled_count' => $unreconciledCount,
                'accounts' => $bankAccountRows,
            ],
        ];
    }

    /**
     * Build the Ethiopian ERCA / MOR monthly VAT & Withholding Tax summary for a fiscal period.
     *
     * @return array{
     *     period: array{
     *         id: int,
     *         name: string,
     *         starts_on: string,
     *         ends_on: string,
     *         starts_on_ec: string,
     *         ends_on_ec: string,
     *         is_closed: bool,
     *     },
     *     vat: array{
     *         taxable_sales_subtotal: float,
     *         gross_output_vat: float,
     *         credit_note_vat_adjustments: float,
     *         net_output_vat: float,
     *         taxable_purchases_subtotal: float,
     *         net_input_vat: float,
     *         net_vat_payable: float,
     *     },
     *     wht: array{
     *         wht_payable: float,
     *         wht_receivable: float,
     *         vendor_payments: list<array{
     *             id: int,
     *             payment_number: string,
     *             payment_date: string,
     *             vendor_name: string,
     *             bill_number: string,
     *             gross_amount: float,
     *             wht_amount: float,
     *             withholding_reference: ?string,
     *             currency: string,
     *         }>,
     *         customer_payments: list<array{
     *             id: int,
     *             payment_number: string,
     *             payment_date: string,
     *             customer_name: string,
     *             invoice_number: string,
     *             gross_amount: float,
     *             wht_amount: float,
     *             withholding_reference: ?string,
     *             currency: string,
     *         }>,
     *     },
     * }
     */
    public function periodTaxSummary(FinanceFiscalPeriod $period): array
    {
        $startDate = $period->starts_on->toDateString();
        $endDate = $period->ends_on->toDateString();

        // Aggregate posted journal lines for the configured statutory tax GL
        // accounts (and user accounts tagged with a tax system_role) in this period
        $taxAggregates = $this->accounts->foldTaxAggregates(FinanceJournalLine::query()
            ->select([
                'finance_accounts.code',
                'finance_accounts.system_role',
                DB::raw('SUM(finance_journal_lines.debit) as total_debit'),
                DB::raw('SUM(finance_journal_lines.credit) as total_credit'),
            ])
            ->join('finance_journal_entries', 'finance_journal_entries.id', '=', 'finance_journal_lines.journal_entry_id')
            ->join('finance_accounts', 'finance_accounts.id', '=', 'finance_journal_lines.account_id')
            ->where('finance_journal_entries.status', 'posted')
            ->where('finance_journal_entries.fiscal_period_id', $period->id)
            ->where(function ($query): void {
                $query->whereIn('finance_accounts.code', $this->accounts->taxSummaryCodes())
                    ->orWhereIn('finance_accounts.system_role', $this->accounts->taxSummaryRoles());
            })
            ->groupBy('finance_accounts.code', 'finance_accounts.system_role')
            ->get());

        $vatOutput = $taxAggregates['vat_payable'] ?? null;
        $grossOutputVat = round((float) ($vatOutput['total_credit'] ?? 0), 2);
        $creditNoteVatAdjustments = round((float) ($vatOutput['total_debit'] ?? 0), 2);
        $netOutputVat = round($grossOutputVat - $creditNoteVatAdjustments, 2);

        $vatInput = $taxAggregates['input_vat'] ?? null;
        $netInputVat = round((float) ($vatInput['total_debit'] ?? 0) - (float) ($vatInput['total_credit'] ?? 0), 2);

        $netVatPayable = round($netOutputVat - $netInputVat, 2);

        $whtPayableRow = $taxAggregates['wht_payable'] ?? null;
        $whtPayable = round((float) ($whtPayableRow['total_credit'] ?? 0) - (float) ($whtPayableRow['total_debit'] ?? 0), 2);

        $whtReceivableRow = $taxAggregates['wht_receivable'] ?? null;
        $whtReceivable = round((float) ($whtReceivableRow['total_debit'] ?? 0) - (float) ($whtReceivableRow['total_credit'] ?? 0), 2);

        // Taxable sales base: posted (non-draft, non-void) invoices dated in period minus credit notes dated in period
        $postedSalesSubtotal = round((float) FinanceInvoice::query()
            ->whereNotIn('status', [InvoiceStatus::Draft->value, InvoiceStatus::Void->value])
            ->whereDate('issue_date', '>=', $startDate)
            ->whereDate('issue_date', '<=', $endDate)
            ->sum('subtotal'), 2);

        $creditNotesSubtotal = round((float) FinanceCreditNote::query()
            ->whereDate('issue_date', '>=', $startDate)
            ->whereDate('issue_date', '<=', $endDate)
            ->sum('subtotal'), 2);

        $taxableSalesSubtotal = round($postedSalesSubtotal - $creditNotesSubtotal, 2);

        // Taxable purchases base: posted (non-draft, non-void) vendor bills dated in period
        $taxablePurchasesSubtotal = round((float) FinanceBill::query()
            ->whereNotIn('status', [BillStatus::Draft->value, BillStatus::Void->value])
            ->whereDate('bill_date', '>=', $startDate)
            ->whereDate('bill_date', '<=', $endDate)
            ->sum('subtotal'), 2);

        // WHT Payable breakdown: vendor bill payments in this period with withholding_amount > 0
        $vendorWhtPayments = FinanceBillPayment::query()
            ->with(['vendor:id,name', 'bill:id,bill_number'])
            ->where('withholding_amount', '>', 0)
            ->whereDate('payment_date', '>=', $startDate)
            ->whereDate('payment_date', '<=', $endDate)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get()
            ->map(function (FinanceBillPayment $payment) use ($startDate): array {
                $cashAmount = round((float) $payment->amount, 2);
                $whtAmount = round((float) $payment->withholding_amount, 2);

                return [
                    'id' => $payment->id,
                    'payment_number' => $payment->payment_number,
                    'payment_date' => $payment->payment_date?->toDateString() ?? $startDate,
                    'vendor_name' => $payment->vendor?->name ?? 'Unknown Vendor',
                    'bill_number' => $payment->bill?->bill_number ?? '—',
                    'gross_amount' => round($cashAmount + $whtAmount, 2),
                    'wht_amount' => $whtAmount,
                    'withholding_reference' => $payment->withholding_reference,
                    'currency' => $payment->currency ?? 'ETB',
                ];
            })
            ->all();

        // WHT Receivable breakdown: customer invoice payments in this period with withholding_amount > 0
        $customerWhtPayments = FinancePayment::query()
            ->with([
                'customer.organization:id,name',
                'customer.contact:id,first_name,last_name',
                'invoice:id,invoice_number',
            ])
            ->where('withholding_amount', '>', 0)
            ->whereDate('payment_date', '>=', $startDate)
            ->whereDate('payment_date', '<=', $endDate)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get()
            ->map(function (FinancePayment $payment) use ($startDate): array {
                $cashAmount = round((float) $payment->amount, 2);
                $whtAmount = round((float) $payment->withholding_amount, 2);
                $customerName = $payment->customer?->organization?->name
                    ?? $payment->customer?->contact?->fullName()
                    ?? ('Customer #'.$payment->customer_id);

                return [
                    'id' => $payment->id,
                    'payment_number' => $payment->payment_number,
                    'payment_date' => $payment->payment_date?->toDateString() ?? $startDate,
                    'customer_name' => $customerName,
                    'invoice_number' => $payment->invoice?->invoice_number ?? '—',
                    'gross_amount' => round($cashAmount + $whtAmount, 2),
                    'wht_amount' => $whtAmount,
                    'withholding_reference' => $payment->withholding_reference,
                    'currency' => $payment->currency ?? 'ETB',
                ];
            })
            ->all();

        return [
            'period' => [
                'id' => $period->id,
                'name' => $period->name,
                'starts_on' => $startDate,
                'ends_on' => $endDate,
                'starts_on_ec' => EthiopianCalendar::format($period->starts_on),
                'ends_on_ec' => EthiopianCalendar::format($period->ends_on),
                'is_closed' => $period->isClosed(),
            ],
            'vat' => [
                'taxable_sales_subtotal' => $taxableSalesSubtotal,
                'gross_output_vat' => $grossOutputVat,
                'credit_note_vat_adjustments' => $creditNoteVatAdjustments,
                'net_output_vat' => $netOutputVat,
                'taxable_purchases_subtotal' => $taxablePurchasesSubtotal,
                'net_input_vat' => $netInputVat,
                'net_vat_payable' => $netVatPayable,
            ],
            'wht' => [
                'wht_payable' => $whtPayable,
                'wht_receivable' => $whtReceivable,
                'vendor_payments' => $vendorWhtPayments,
                'customer_payments' => $customerWhtPayments,
            ],
            'tax_position' => app(FinanceTaxRuleService::class)->computeForPeriod($period),
        ];
    }
}
