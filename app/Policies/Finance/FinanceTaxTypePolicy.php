<?php

namespace App\Policies\Finance;

use App\Models\FinanceTaxType;
use App\Models\User;

class FinanceTaxTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance_settings.view');
    }

    public function view(User $user, FinanceTaxType $taxType): bool
    {
        return $user->can('finance_settings.view');
    }

    public function create(User $user): bool
    {
        return $user->can('finance_settings.manage');
    }

    public function update(User $user, FinanceTaxType $taxType): bool
    {
        return $user->can('finance_settings.manage');
    }
}
