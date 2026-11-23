<?php

namespace App\Policies;

use App\Models\InventoryItem;
use App\Models\User;

class InventoryItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('inventory.items_view');
    }

    public function view(User $user, InventoryItem $item): bool
    {
        return $user->can('inventory.items_view');
    }

    public function create(User $user): bool
    {
        return $user->can('inventory.items_create');
    }

    public function update(User $user, InventoryItem $item): bool
    {
        return $user->can('inventory.items_edit');
    }

    public function delete(User $user, InventoryItem $item): bool
    {
        return $user->can('inventory.items_archive');
    }

    public function viewCost(User $user): bool
    {
        return $user->can('inventory.costs_view');
    }
}
