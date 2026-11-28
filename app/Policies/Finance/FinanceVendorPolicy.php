<?php

namespace App\Policies\Finance;

use App\Models\FinanceVendor;
use App\Models\User;

class FinanceVendorPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finance_payables.view') || $actor->can('procurement_orders.view');
    }

    public function view(User $actor, FinanceVendor $vendor): bool
    {
        return $actor->can('finance_payables.view') || $actor->can('procurement_orders.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('finance_payables.create') || $actor->can('procurement_orders.create');
    }

    public function update(User $actor, FinanceVendor $vendor): bool
    {
        return $actor->can('finance_payables.update') || $actor->can('procurement_orders.update');
    }
}
