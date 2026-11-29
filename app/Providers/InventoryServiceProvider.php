<?php

namespace App\Providers;

use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Policies\InventoryItemPolicy;
use App\Policies\InventoryWarehousePolicy;
use App\Services\Inventory\AssignmentService;
use App\Services\Inventory\ItemCodeGenerator;
use App\Services\Inventory\MaintenanceService;
use App\Services\Inventory\MaterialRequestService;
use App\Services\Inventory\StockMovementService;
use App\Services\Inventory\TransferService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ItemCodeGenerator::class);
        $this->app->singleton(StockMovementService::class);
        $this->app->singleton(MaterialRequestService::class);
        $this->app->singleton(TransferService::class);
        $this->app->singleton(AssignmentService::class);
        $this->app->singleton(MaintenanceService::class);
    }

    public function boot(): void
    {
        Gate::policy(InventoryItem::class, InventoryItemPolicy::class);
        Gate::policy(InventoryWarehouse::class, InventoryWarehousePolicy::class);
    }
}
