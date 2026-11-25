<?php

namespace App\Policies\Finance;

use App\Models\FinanceExpenseCategory;
use App\Models\User;

class FinanceExpenseCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance_settings.view');
    }

    public function view(User $user, FinanceExpenseCategory $category): bool
    {
        return $user->can('finance_settings.view');
    }

    public function create(User $user): bool
    {
        return $user->can('finance_settings.manage');
    }

    public function update(User $user, FinanceExpenseCategory $category): bool
    {
        return $user->can('finance_settings.manage');
    }
}
