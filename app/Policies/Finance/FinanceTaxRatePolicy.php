<?php

namespace App\Policies\Finance;

use App\Models\FinanceTaxRate;
use App\Models\User;

class FinanceTaxRatePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finance_settings.view');
    }

    public function view(User $actor, FinanceTaxRate $taxRate): bool
    {
        return $actor->can('finance_settings.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('finance_settings.manage');
    }

    public function update(User $actor, FinanceTaxRate $taxRate): bool
    {
        return $actor->can('finance_settings.manage');
    }

    public function delete(User $actor, FinanceTaxRate $taxRate): bool
    {
        return $actor->can('finance_settings.manage');
    }
}
