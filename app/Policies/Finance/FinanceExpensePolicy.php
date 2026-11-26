<?php

namespace App\Policies\Finance;

use App\Enums\Finance\ExpenseStatus;
use App\Models\FinanceExpense;
use App\Models\User;

class FinanceExpensePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finance_expenses.view');
    }

    public function view(User $actor, FinanceExpense $expense): bool
    {
        return $actor->can('finance_expenses.view') || (int) $expense->submitted_by_user_id === (int) $actor->getKey();
    }

    public function create(User $actor): bool
    {
        return $actor->can('finance_expenses.create');
    }

    public function approve(User $actor, FinanceExpense $expense): bool
    {
        return $expense->status === ExpenseStatus::Submitted
            && (int) $expense->submitted_by_user_id !== (int) $actor->getKey()
            && $actor->can('finance_expenses.approve');
    }

    public function reject(User $actor, FinanceExpense $expense): bool
    {
        return $expense->status === ExpenseStatus::Submitted
            && (int) $expense->submitted_by_user_id !== (int) $actor->getKey()
            && $actor->can('finance_expenses.reject');
    }

    public function pay(User $actor, FinanceExpense $expense): bool
    {
        return $expense->status === ExpenseStatus::Approved
            && (int) $expense->submitted_by_user_id !== (int) $actor->getKey()
            && $actor->can('finance_expenses.pay');
    }
}
