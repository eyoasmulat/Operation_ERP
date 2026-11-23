<?php

namespace App\Services\Finance;

use App\Enums\Finance\ExpenseStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceExpense;
use App\Models\FinanceExpenseCategory;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceExpenseService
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
    public function submit(array $data, ?UploadedFile $receipt, User $actor): FinanceExpense
    {
        $receiptPath = null;
        $receiptName = null;

        if ($receipt !== null) {
            $receiptPath = $receipt->store('finance/expenses', 'local');
            $receiptName = $receipt->getClientOriginalName();
        }

        $actor->loadMissing('employeeProfile');
        $employee = $actor->employeeProfile;

        return DB::transaction(function () use ($data, $actor, $employee, $receiptPath, $receiptName): FinanceExpense {
            $category = FinanceExpenseCategory::query()->findOrFail((int) $data['expense_category_id']);
            $expenseAccountId = ! empty($data['expense_account_id'])
                ? (int) $data['expense_account_id']
                : $category->default_account_id;

            $expense = FinanceExpense::query()->create([
                'expense_number' => $this->ids->next('finance_expense'),
                'employee_profile_id' => $employee?->id,
                'submitted_by_user_id' => $actor->getKey(),
                'organizational_unit_id' => ! empty($data['organizational_unit_id'])
                    ? (int) $data['organizational_unit_id']
                    : $employee?->organizational_unit_id,
                'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
                'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'expense_account_id' => $expenseAccountId,
                'expense_category_id' => $category->id,
                'title' => trim((string) $data['title']),
                'category' => $category->name,
                'expense_date' => $data['expense_date'],
                'amount' => round((float) $data['amount'], 2),
                'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
                'status' => ExpenseStatus::Submitted->value,
                'merchant' => isset($data['merchant']) ? trim((string) $data['merchant']) ?: null : null,
                'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
                'receipt_path' => $receiptPath,
                'receipt_name' => $receiptName,
            ]);

            $this->audit->record(
                'finance_expense.submitted',
                $expense,
                null,
                ['expense_number' => $expense->expense_number, 'amount' => (float) $expense->amount],
                null,
                $actor,
            );

            DB::afterCommit(fn () => $this->notifications->notifyExpenseSubmitted($expense));

            return $expense;
        });
    }

    public function approve(FinanceExpense $expense, User $actor): FinanceExpense
    {
        return DB::transaction(function () use ($expense, $actor): FinanceExpense {
            $locked = FinanceExpense::query()->lockForUpdate()->findOrFail($expense->id);

            if ($locked->status !== ExpenseStatus::Submitted) {
                throw ValidationException::withMessages([
                    'expense' => 'Only pending expense claims can be approved.',
                ]);
            }

            $expenseAccount = $locked->expense_account_id
                ? FinanceAccount::query()->findOrFail($locked->expense_account_id)
                : $this->requireAccountByCode('5000', 'Operating Expenses (5000)');

            $payableAccount = $this->requireAccountByCode('2200', 'Employee Expenses Payable (2200)');
            $amount = round((float) $locked->amount, 2);

            $journal = $this->journals->post(
                entryDate: $locked->expense_date,
                description: "Expense Claim {$locked->expense_number} — {$locked->title}",
                lines: [
                    [
                        'account_id' => $expenseAccount->id,
                        'cost_center_id' => $locked->cost_center_id,
                        'description' => $locked->title,
                        'debit' => $amount,
                        'credit' => 0,
                    ],
                    [
                        'account_id' => $payableAccount->id,
                        'cost_center_id' => $locked->cost_center_id,
                        'description' => "Payable — {$locked->expense_number}",
                        'debit' => 0,
                        'credit' => $amount,
                    ],
                ],
                actor: $actor,
                referenceType: 'expense_approval',
                referenceId: (int) $locked->id,
                currency: $locked->currency,
            );

            $locked->update([
                'status' => ExpenseStatus::Approved->value,
                'expense_account_id' => $expenseAccount->id,
                'approved_by' => $actor->getKey(),
                'approved_at' => now(),
                'approval_journal_entry_id' => $journal->id,
            ]);

            $this->audit->record(
                'finance_expense.approved',
                $locked,
                ['status' => ExpenseStatus::Submitted->value],
                ['status' => ExpenseStatus::Approved->value, 'journal_entry_id' => $journal->id],
                null,
                $actor,
            );

            $fresh = $locked->fresh();
            DB::afterCommit(function () use ($fresh): void {
                $this->notifications->notifyExpenseApproved($fresh);
                $this->notifications->checkCostCenterBudget($fresh->cost_center_id);
            });

            return $fresh;
        });
    }

    public function reject(FinanceExpense $expense, string $reason, User $actor): FinanceExpense
    {
        return DB::transaction(function () use ($expense, $reason, $actor): FinanceExpense {
            $locked = FinanceExpense::query()->lockForUpdate()->findOrFail($expense->id);

            if ($locked->status !== ExpenseStatus::Submitted) {
                throw ValidationException::withMessages([
                    'expense' => 'Only pending expense claims can be rejected.',
                ]);
            }

            $locked->update([
                'status' => ExpenseStatus::Rejected->value,
                'rejected_by' => $actor->getKey(),
                'rejected_at' => now(),
                'rejection_reason' => trim($reason),
            ]);

            $this->audit->record(
                'finance_expense.rejected',
                $locked,
                ['status' => ExpenseStatus::Submitted->value],
                ['status' => ExpenseStatus::Rejected->value, 'reason' => trim($reason)],
                null,
                $actor,
            );

            $fresh = $locked->fresh();
            DB::afterCommit(fn () => $this->notifications->notifyExpenseRejected($fresh));

            return $fresh;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function markPaid(FinanceExpense $expense, array $data, User $actor): FinanceExpense
    {
        return DB::transaction(function () use ($expense, $data, $actor): FinanceExpense {
            $locked = FinanceExpense::query()->lockForUpdate()->findOrFail($expense->id);

            if ($locked->status !== ExpenseStatus::Approved) {
                throw ValidationException::withMessages([
                    'expense' => 'Only approved expense claims can be marked as paid.',
                ]);
            }

            $payableAccount = $this->requireAccountByCode('2200', 'Employee Expenses Payable (2200)');
            $paymentAccount = ! empty($data['payment_account_id'])
                ? FinanceAccount::query()->findOrFail((int) $data['payment_account_id'])
                : $this->requireAccountByCode('1000', 'Cash & Bank (1000)');

            if ($paymentAccount->code === '1100') {
                throw ValidationException::withMessages([
                    'payment_account_id' => 'Payment account cannot be Accounts Receivable (1100). Choose a Cash or Bank account.',
                ]);
            }

            $amount = round((float) $locked->amount, 2);
            $paymentDate = (string) ($data['payment_date'] ?? now()->toDateString());

            $journal = $this->journals->post(
                entryDate: $paymentDate,
                description: "Reimbursement for {$locked->expense_number}",
                lines: [
                    [
                        'account_id' => $payableAccount->id,
                        'cost_center_id' => $locked->cost_center_id,
                        'description' => "Clear payable — {$locked->expense_number}",
                        'debit' => $amount,
                        'credit' => 0,
                    ],
                    [
                        'account_id' => $paymentAccount->id,
                        'cost_center_id' => $locked->cost_center_id,
                        'description' => "Cash payout — {$locked->expense_number}",
                        'debit' => 0,
                        'credit' => $amount,
                    ],
                ],
                actor: $actor,
                referenceType: 'expense_payment',
                referenceId: (int) $locked->id,
                currency: $locked->currency,
            );

            $locked->update([
                'status' => ExpenseStatus::Paid->value,
                'paid_by' => $actor->getKey(),
                'paid_at' => now(),
                'payment_reference' => trim((string) $data['payment_reference']),
                'payment_account_id' => $paymentAccount->id,
                'payment_journal_entry_id' => $journal->id,
            ]);

            $this->audit->record(
                'finance_expense.paid',
                $locked,
                ['status' => ExpenseStatus::Approved->value],
                [
                    'status' => ExpenseStatus::Paid->value,
                    'payment_reference' => trim((string) $data['payment_reference']),
                    'journal_entry_id' => $journal->id,
                ],
                null,
                $actor,
            );

            $fresh = $locked->fresh();
            DB::afterCommit(fn () => $this->notifications->notifyExpensePaid($fresh));

            return $fresh;
        });
    }

    private function requireAccountByCode(string $code, string $label): FinanceAccount
    {
        $account = FinanceAccount::query()->where('code', $code)->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'expense' => "Required system account {$label} is missing. Run FinanceFoundationSeeder or create account {$code}.",
            ]);
        }

        return $account;
    }
}
