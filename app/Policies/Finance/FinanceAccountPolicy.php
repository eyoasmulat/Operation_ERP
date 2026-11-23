<?php

namespace App\Policies\Finance;

use App\Models\FinanceAccount;
use App\Models\User;

class FinanceAccountPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finance_accounts.view');
    }

    public function view(User $actor, FinanceAccount $account): bool
    {
        return $actor->can('finance_accounts.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('finance_accounts.create');
    }

    public function update(User $actor, FinanceAccount $account): bool
    {
        return $actor->can('finance_accounts.update');
    }

    public function deactivate(User $actor, FinanceAccount $account): bool
    {
        return $actor->can('finance_accounts.deactivate');
    }
}
