<?php

namespace App\Policies\Finance;

use App\Models\FinanceBankAccount;
use App\Models\User;

class FinanceBankAccountPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finance_settings.view') || $actor->can('finance_accounts.view');
    }

    public function view(User $actor, FinanceBankAccount $bankAccount): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $actor->can('finance_settings.manage');
    }

    public function update(User $actor, FinanceBankAccount $bankAccount): bool
    {
        return $actor->can('finance_settings.manage');
    }

    public function reconcile(User $actor, FinanceBankAccount $bankAccount): bool
    {
        return $actor->can('finance_settings.manage');
    }
}
