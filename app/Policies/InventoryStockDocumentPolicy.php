<?php

namespace App\Policies;

use App\Models\InventoryWarehouse;
use App\Models\User;

class InventoryStockDocumentPolicy
{
    public function createGrn(User $user): bool
    {
        return $user->can('inventory.grn_create');
    }

    public function postGrn(User $user): bool
    {
        return $user->can('inventory.grn_post');
    }

    public function createRequest(User $user): bool
    {
        return $user->can('inventory.requests_create');
    }

    public function approveRequest(User $user): bool
    {
        return $user->can('inventory.requests_approve');
    }

    public function issueRequest(User $user): bool
    {
        return $user->can('inventory.requests_issue');
    }

    public function createTransfer(User $user): bool
    {
        return $user->can('inventory.transfers_create');
    }

    public function dispatchTransfer(User $user): bool
    {
        return $user->can('inventory.transfers_dispatch');
    }

    public function receiveTransfer(User $user): bool
    {
        return $user->can('inventory.transfers_receive');
    }

    public function createStocktake(User $user): bool
    {
        return $user->can('inventory.stocktake_create');
    }

    public function recordStocktake(User $user): bool
    {
        return $user->can('inventory.stocktake_record');
    }

    public function approveStocktake(User $user): bool
    {
        return $user->can('inventory.stocktake_approve');
    }
}
