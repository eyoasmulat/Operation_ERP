<?php

namespace App\Services\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\BillStatus;
use App\Enums\Finance\InvoiceStatus;
use App\Models\FinanceBill;
use App\Models\FinanceCostCenter;
use App\Models\FinanceCostCenterBudget;
use App\Models\FinanceExpense;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalLine;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Collection;

final class FinanceNotificationService
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
    ) {}

    public function notifyExpenseSubmitted(FinanceExpense $expense): void
    {
        $expense->loadMissing('submitter:id,name');
        $approvers = $this->activeUsersWithPermission('finance_expenses.approve')
            ->reject(fn (User $u): bool => (int) $u->id === (int) $expense->submitted_by_user_id);

        if ($approvers->isEmpty()) {
            return;
        }

        $submitter = $expense->submitter?->name ?? 'An employee';
        $amount = number_format((float) $expense->amount, 2).' '.$expense->currency;

        $this->dispatcher->send(
            eventKey: 'finance.expense_submitted',
            recipients: $approvers,
            title: "Expense claim {$expense->expense_number} awaiting approval",
            body: "{$submitter} submitted \"{$expense->title}\" for {$amount}.",
            url: "/finance/expenses/{$expense->id}",
            meta: ['expense_id' => $expense->id, 'expense_number' => $expense->expense_number],
        );
    }

    public function notifyExpenseApproved(FinanceExpense $expense): void
    {
        $expense->loadMissing('submitter:id,name,email');
        if ($expense->submitter === null) {
            return;
        }

        $amount = number_format((float) $expense->amount, 2).' '.$expense->currency;

        $this->dispatcher->send(
            eventKey: 'finance.expense_approved',
            recipients: [$expense->submitter],
            title: "Expense claim {$expense->expense_number} approved",
            body: "Your expense claim \"{$expense->title}\" ({$amount}) has been approved and queued for reimbursement.",
            url: "/finance/expenses/{$expense->id}",
            meta: ['expense_id' => $expense->id, 'expense_number' => $expense->expense_number],
        );
    }

    public function notifyExpenseRejected(FinanceExpense $expense): void
    {
        $expense->loadMissing('submitter:id,name,email');
        if ($expense->submitter === null) {
            return;
        }

        $reason = $expense->rejection_reason ?: 'No reason specified.';

        $this->dispatcher->send(
            eventKey: 'finance.expense_rejected',
            recipients: [$expense->submitter],
            title: "Expense claim {$expense->expense_number} rejected",
            body: "Your expense claim \"{$expense->title}\" was rejected. Reason: {$reason}",
            url: "/finance/expenses/{$expense->id}",
            meta: ['expense_id' => $expense->id, 'expense_number' => $expense->expense_number],
        );
    }

    public function notifyExpensePaid(FinanceExpense $expense): void
    {
        $expense->loadMissing('submitter:id,name,email');
        if ($expense->submitter === null) {
            return;
        }

        $amount = number_format((float) $expense->amount, 2).' '.$expense->currency;
        $ref = $expense->payment_reference ?: 'N/A';

        $this->dispatcher->send(
            eventKey: 'finance.expense_paid',
            recipients: [$expense->submitter],
            title: "Expense claim {$expense->expense_number} reimbursed",
            body: "Your expense claim \"{$expense->title}\" ({$amount}) has been marked as paid. Payment Reference: {$ref}.",
            url: "/finance/expenses/{$expense->id}",
            meta: ['expense_id' => $expense->id, 'payment_reference' => $ref],
        );
    }

    /**
     * Evaluate a Cost Center's annual budget utilization after an expense/bill posts
     * and alert the Cost Center manager + finance admins at >=80% and >=100%.
     */
    public function checkCostCenterBudget(?int $costCenterId): void
    {
        if ($costCenterId === null) {
            return;
        }

        $cc = FinanceCostCenter::query()->with('manager:id,name,email')->find($costCenterId);
        if ($cc === null || ! $cc->is_active) {
            return;
        }

        $today = now()->toDateString();
        $activeYear = FinanceFiscalYear::query()
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->where('status', 'open')
            ->first();

        $activePeriod = $activeYear === null
            ? FinanceFiscalPeriod::query()
                ->whereDate('starts_on', '<=', $today)
                ->whereDate('ends_on', '>=', $today)
                ->where('status', 'open')
                ->first()
            : null;

        $budgetRow = $activeYear !== null
            ? FinanceCostCenterBudget::query()
                ->where('cost_center_id', $cc->id)
                ->where('fiscal_year_id', $activeYear->id)
                ->first()
            : ($activePeriod !== null
                ? FinanceCostCenterBudget::query()
                    ->where('cost_center_id', $cc->id)
                    ->where('fiscal_period_id', $activePeriod->id)
                    ->first()
                : null);

        $postedBatchBudgets = app(FinanceBudgetService::class)->postedTotalsByCostCenter(
            fiscalYearId: $activeYear?->id,
            startsOn: $activePeriod?->starts_on?->toDateString(),
            endsOn: $activePeriod?->ends_on?->toDateString(),
        );

        $effectiveBudget = $postedBatchBudgets[$cc->id]
            ?? (($activeYear !== null || $activePeriod !== null)
                ? $budgetRow?->budget_amount
                : $cc->annual_budget);

        if ($effectiveBudget === null || (float) $effectiveBudget <= 0) {
            return;
        }

        $yearPeriodIds = $activeYear !== null
            ? FinanceFiscalPeriod::query()->where('fiscal_year_id', $activeYear->id)->pluck('id')->all()
            : null;

        $year = now()->year;
        $actualExpense = (float) FinanceJournalLine::query()
            ->join('finance_journal_entries', 'finance_journal_entries.id', '=', 'finance_journal_lines.journal_entry_id')
            ->join('finance_accounts', 'finance_accounts.id', '=', 'finance_journal_lines.account_id')
            ->where('finance_journal_entries.status', 'posted')
            ->when(
                $yearPeriodIds !== null && $yearPeriodIds !== [],
                fn ($q) => $q->whereIn('finance_journal_entries.fiscal_period_id', $yearPeriodIds),
                fn ($q) => $q->when(
                    $activePeriod !== null,
                    fn ($sub) => $sub->where('finance_journal_entries.fiscal_period_id', $activePeriod->id),
                    fn ($sub) => $sub->whereYear('finance_journal_entries.entry_date', $year),
                ),
            )
            ->where('finance_journal_lines.cost_center_id', $cc->id)
            ->where('finance_accounts.type', AccountType::Expense->value)
            ->selectRaw('COALESCE(SUM(finance_journal_lines.debit - finance_journal_lines.credit), 0) as net')
            ->value('net');

        $budget = round((float) $effectiveBudget, 2);
        $utilization = round(($actualExpense / $budget) * 100, 1);

        if ($utilization < 80) {
            return;
        }

        $tier = $utilization >= 100 ? 'over_budget' : 'near_limit';
        $recipients = $this->activeUsersWithPermission('finance_settings.manage');
        if ($cc->manager !== null) {
            $recipients = $recipients->push($cc->manager);
        }

        $currency = $cc->currency ?: 'ETB';
        $title = $tier === 'over_budget'
            ? "Over Budget: {$cc->code} ({$cc->name}) at {$utilization}%"
            : "Budget Warning: {$cc->code} ({$cc->name}) at {$utilization}%";

        $body = sprintf(
            'Cost center %s (%s) has spent %s %s against its %s %s annual budget for %d (%.1f%%).',
            $cc->code,
            $cc->name,
            number_format($actualExpense, 2),
            $currency,
            number_format($budget, 2),
            $currency,
            $year,
            $utilization,
        );

        $this->dispatcher->send(
            eventKey: 'finance.cost_center_budget_alert',
            recipients: $recipients,
            title: $title,
            body: $body,
            url: '/finance/journals',
            meta: [
                'cost_center_id' => $cc->id,
                'tier' => $tier,
                'utilization_pct' => $utilization,
            ],
            subjectType: FinanceCostCenter::class,
            subjectId: $cc->id,
            dedupeKey: "finance_cc_budget:{$cc->id}:{$year}:{$tier}",
        );
    }

    /**
     * Scan open AR invoices and AP vendor bills and dispatch deduped overdue / due-soon alerts.
     *
     * @return array{invoices_notified: int, bills_due_soon: int, bills_overdue: int}
     */
    public function dispatchDueReminders(): array
    {
        $today = now()->startOfDay();
        $dueSoonCutoff = $today->copy()->addDays(3);

        $invoicesNotified = 0;
        $billsDueSoon = 0;
        $billsOverdue = 0;

        // 1. Overdue Customer Invoices (AR)
        $arRecipients = $this->activeUsersWithPermission('finance_invoices.view');
        if ($arRecipients->isNotEmpty()) {
            $overdueInvoices = FinanceInvoice::query()
                ->with(['customer.organization:id,name', 'customer.contact:id,first_name,last_name'])
                ->whereIn('status', [
                    InvoiceStatus::Sent->value,
                    InvoiceStatus::PartiallyPaid->value,
                    InvoiceStatus::Overdue->value,
                ])
                ->where('balance_due', '>', 0)
                ->whereDate('due_date', '<', $today->toDateString())
                ->get();

            foreach ($overdueInvoices as $inv) {
                $daysOverdue = (int) $inv->due_date->copy()->startOfDay()->diffInDays($today);
                $milestone = $this->overdueMilestone($daysOverdue);
                $customerName = $inv->customer?->organization?->name ?? $inv->customer?->contact?->fullName() ?? 'Customer';
                $balance = number_format((float) $inv->balance_due, 2).' '.$inv->currency;

                $this->dispatcher->send(
                    eventKey: 'finance.invoice_overdue',
                    recipients: $arRecipients,
                    title: "Invoice {$inv->invoice_number} is {$daysOverdue} day(s) overdue",
                    body: "{$customerName} has an unpaid balance of {$balance} (due {$inv->due_date->toDateString()}).",
                    url: "/finance/invoices/{$inv->id}",
                    meta: ['invoice_id' => $inv->id, 'days_overdue' => $daysOverdue],
                    subjectType: FinanceInvoice::class,
                    subjectId: $inv->id,
                    dedupeKey: "finance_inv_overdue:{$inv->id}:{$milestone}",
                );
                $invoicesNotified++;
            }
        }

        // 2. Upcoming & Overdue Vendor Bills (AP)
        $apRecipients = $this->activeUsersWithPermission('finance_payables.view');
        if ($apRecipients->isNotEmpty()) {
            $openBills = FinanceBill::query()
                ->with('vendor:id,name')
                ->whereIn('status', [
                    BillStatus::Posted->value,
                    BillStatus::PartiallyPaid->value,
                    BillStatus::Overdue->value,
                ])
                ->where('balance_due', '>', 0)
                ->whereDate('due_date', '<=', $dueSoonCutoff->toDateString())
                ->get();

            foreach ($openBills as $bill) {
                $dueDate = $bill->due_date->copy()->startOfDay();
                $vendorName = $bill->vendor?->name ?? 'Vendor';
                $balance = number_format((float) $bill->balance_due, 2).' '.$bill->currency;

                if ($dueDate->isBefore($today)) {
                    $daysOverdue = (int) $dueDate->diffInDays($today);
                    $milestone = $this->overdueMilestone($daysOverdue);

                    $this->dispatcher->send(
                        eventKey: 'finance.bill_overdue',
                        recipients: $apRecipients,
                        title: "Vendor bill {$bill->bill_number} is {$daysOverdue} day(s) overdue",
                        body: "Payment of {$balance} to {$vendorName} was due on {$dueDate->toDateString()}.",
                        url: "/finance/bills/{$bill->id}",
                        meta: ['bill_id' => $bill->id, 'days_overdue' => $daysOverdue],
                        subjectType: FinanceBill::class,
                        subjectId: $bill->id,
                        dedupeKey: "finance_bill_overdue:{$bill->id}:{$milestone}",
                    );
                    $billsOverdue++;
                } else {
                    $daysLeft = (int) $today->diffInDays($dueDate);

                    $this->dispatcher->send(
                        eventKey: 'finance.bill_due_soon',
                        recipients: $apRecipients,
                        title: "Vendor bill {$bill->bill_number} due in {$daysLeft} day(s)",
                        body: "Payment of {$balance} to {$vendorName} is due on {$dueDate->toDateString()}.",
                        url: "/finance/bills/{$bill->id}",
                        meta: ['bill_id' => $bill->id, 'days_left' => $daysLeft],
                        subjectType: FinanceBill::class,
                        subjectId: $bill->id,
                        dedupeKey: "finance_bill_due_soon:{$bill->id}:{$dueDate->toDateString()}",
                    );
                    $billsDueSoon++;
                }
            }
        }

        return [
            'invoices_notified' => $invoicesNotified,
            'bills_due_soon' => $billsDueSoon,
            'bills_overdue' => $billsOverdue,
        ];
    }

    private function overdueMilestone(int $daysOverdue): string
    {
        return match (true) {
            $daysOverdue >= 30 => '30d',
            $daysOverdue >= 7 => '7d',
            default => '1d',
        };
    }

    /**
     * @return Collection<int, User>
     */
    private function activeUsersWithPermission(string $permission): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->get()
            ->filter(fn (User $u): bool => $u->can($permission))
            ->values();
    }
}
