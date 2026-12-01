<?php

namespace App\Policies\Finance;

use App\Models\FinanceBill;
use App\Models\User;

class FinanceBillPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finance_payables.view');
    }

    public function view(User $actor, FinanceBill $bill): bool
    {
        return $actor->can('finance_payables.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('finance_payables.create');
    }

    public function update(User $actor, FinanceBill $bill): bool
    {
        return $bill->isDraft() && $actor->can('finance_payables.update');
    }

    public function post(User $actor, FinanceBill $bill): bool
    {
        return $bill->isDraft() && $actor->can('finance_payables.post');
    }

    public function recordPayment(User $actor, FinanceBill $bill): bool
    {
        return ! $bill->isDraft() && ! $bill->isVoid() && ! $bill->isPaid() && $actor->can('finance_payables.pay');
    }

    public function void(User $actor, FinanceBill $bill): bool
    {
        return ! $bill->isVoid() && (float) $bill->amount_paid <= 0 && $actor->can('finance_payables.void');
    }
}
