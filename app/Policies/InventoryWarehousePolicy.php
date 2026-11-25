<?php

namespace App\Policies;

use App\Models\InventoryWarehouse;
use App\Models\User;

class InventoryWarehousePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('inventory.warehouses_view') || $user->can('inventory.stock_view');
    }

    public function view(User $user, InventoryWarehouse $warehouse): bool
    {
        if ($user->can('inventory.warehouses_view')) {
            return true;
        }

        return $warehouse->manager_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->can('inventory.warehouses_manage');
    }

    public function update(User $user, InventoryWarehouse $warehouse): bool
    {
        if ($user->can('inventory.warehouses_manage')) {
            return true;
        }

        return $warehouse->manager_id === $user->id;
    }

    public function delete(User $user, InventoryWarehouse $warehouse): bool
    {
        return $user->can('inventory.warehouses_manage');
    }
}
