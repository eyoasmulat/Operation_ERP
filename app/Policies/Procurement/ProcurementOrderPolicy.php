<?php

namespace App\Policies\Procurement;

use App\Enums\Procurement\PurchaseOrderStatus;
use App\Models\ProcurementOrder;
use App\Models\User;

class ProcurementOrderPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('procurement_orders.view');
    }

    public function view(User $actor, ProcurementOrder $order): bool
    {
        return $actor->can('procurement_orders.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('procurement_orders.create');
    }

    public function update(User $actor, ProcurementOrder $order): bool
    {
        return $order->isDraft() && $actor->can('procurement_orders.update');
    }

    public function issue(User $actor, ProcurementOrder $order): bool
    {
        return $order->isDraft() && $actor->can('procurement_orders.issue');
    }

    public function receive(User $actor, ProcurementOrder $order): bool
    {
        return $order->isReceivable() && $actor->can('procurement_orders.receive');
    }

    public function convertToBill(User $actor, ProcurementOrder $order): bool
    {
        return $order->isBillable() && $actor->can('procurement_orders.convert_to_bill');
    }

    public function cancel(User $actor, ProcurementOrder $order): bool
    {
        return in_array($order->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Issued], true)
            && $actor->can('procurement_orders.cancel');
    }
}
