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

    public function stockIn(User $user, InventoryItem $item): bool
    {
        return $user->can('inventory.items_edit');
    }

    public function export(User $user): bool
    {
        return $user->can('inventory.items_view');
    }

    public function delete(User $user, InventoryItem $item): bool
    {
        return $user->can('inventory.items_archive');
    }
}
