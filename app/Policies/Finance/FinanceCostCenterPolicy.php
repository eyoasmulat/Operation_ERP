<?php

namespace App\Policies\Finance;

use App\Models\FinanceCostCenter;
use App\Models\User;

class FinanceCostCenterPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finance_settings.view');
    }

    public function view(User $actor, FinanceCostCenter $costCenter): bool
    {
        return $actor->can('finance_settings.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('finance_settings.manage');
    }

    public function update(User $actor, FinanceCostCenter $costCenter): bool
    {
        return $actor->can('finance_settings.manage');
    }

    public function delete(User $actor, FinanceCostCenter $costCenter): bool
    {
        return $actor->can('finance_settings.manage');
    }
}
