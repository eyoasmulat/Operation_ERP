<?php

namespace App\Policies\Finance;

use App\Models\FinanceFiscalPeriod;
use App\Models\User;

class FinanceFiscalPeriodPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finance_settings.view');
    }

    public function view(User $actor, FinanceFiscalPeriod $period): bool
    {
        return $actor->can('finance_settings.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('finance_settings.manage');
    }

    public function update(User $actor, FinanceFiscalPeriod $period): bool
    {
        return $actor->can('finance_settings.manage');
    }
}
