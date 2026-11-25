<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\InventoryStockLevel;
use App\Models\InventoryStockMovement;
use App\Models\InventoryWarehouse;
use App\Policies\InventoryItemPolicy;
use App\Policies\InventoryWarehousePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\Inventory\CostingService::class);
        $this->app->singleton(\App\Services\Inventory\StockMovementService::class);
        $this->app->singleton(\App\Services\Inventory\StocktakeService::class);
        $this->app->singleton(\App\Services\Inventory\SerialNumberService::class);
        $this->app->singleton(\App\Services\Inventory\BatchExpiryService::class);
    }

    public function boot(PermissionRegistry $registry): void
    {
        // 1. Register Policies
        Gate::policy(InventoryItem::class, InventoryItemPolicy::class);
        Gate::policy(InventoryWarehouse::class, InventoryWarehousePolicy::class);

        // 2. Register Granular Permissions in the ERP Permission Registry
        $registry->module('inventory', [
            'categories_manage' => [
                'label' => 'Manage item categories',
                'description' => 'Create, edit, and organize item categories.',
            ],
            'units_manage' => [
                'label' => 'Manage units of measure',
                'description' => 'Define units and conversion factors.',
            ],
            'items_view' => [
                'label' => 'View items',
                'description' => 'Browse and view catalog items and specifications.',
            ],
            'items_create' => [
                'label' => 'Create items',
                'description' => 'Add new items to the inventory catalog.',
            ],
            'items_edit' => [
                'label' => 'Edit items',
                'description' => 'Update item details, reorder levels, and tracking types.',
            ],
            'items_archive' => [
                'label' => 'Archive items',
                'description' => 'Deactivate or soft-delete catalog items.',
            ],
            'warehouses_view' => [
                'label' => 'View warehouses',
                'description' => 'View warehouses, interior locations, and storage details.',
            ],
            'warehouses_manage' => [
                'label' => 'Manage warehouses',
                'description' => 'Create and configure warehouses and locations.',
                'sensitive' => true,
            ],
            'stock_view' => [
                'label' => 'View stock levels',
                'description' => 'View on-hand, reserved, and available stock quantities.',
            ],
            'ledger_view' => [
                'label' => 'View stock ledger',
                'description' => 'View the immutable stock movement transaction history.',
            ],
            'grn_create' => [
                'label' => 'Create goods receipt',
                'description' => 'Draft incoming goods receipt documents (GRN).',
            ],
            'grn_post' => [
                'label' => 'Post goods receipt',
                'description' => 'Confirm and post goods receipts into stock ledger.',
                'sensitive' => true,
            ],
            'requests_create' => [
                'label' => 'Create material requests',
                'description' => 'Request materials for projects, tickets, or departments.',
            ],
            'requests_approve' => [
                'label' => 'Approve material requests',
                'description' => 'Approve or reject material requests.',
                'sensitive' => true,
            ],
            'requests_issue' => [
                'label' => 'Issue materials',
                'description' => 'Issue approved materials out of warehouse stock.',
            ],
            'transfers_create' => [
                'label' => 'Create stock transfers',
                'description' => 'Create inter-warehouse stock transfer requests.',
            ],
            'transfers_dispatch' => [
                'label' => 'Dispatch stock transfers',
                'description' => 'Dispatch items from source warehouse (in-transit).',
            ],
            'transfers_receive' => [
                'label' => 'Receive stock transfers',
                'description' => 'Confirm receipt of transferred items at destination.',
            ],
            'stocktake_create' => [
                'label' => 'Create stocktake',
                'description' => 'Initiate physical inventory count sheets.',
            ],
            'stocktake_record' => [
                'label' => 'Record stocktake counts',
                'description' => 'Input physical counted quantities.',
            ],
            'stocktake_approve' => [
                'label' => 'Approve stocktake variances',
                'description' => 'Approve variances and post adjustments.',
                'critical' => true,
            ],
            'serials_manage' => [
                'label' => 'Manage serial numbers',
                'description' => 'Register, track, and assign individual unit serials.',
            ],
            'batches_manage' => [
                'label' => 'Manage batches and expiry',
                'description' => 'Track batch numbers and monitor expiration dates.',
            ],
            'costs_view' => [
                'label' => 'View stock costs and valuation',
                'description' => 'View item costs, moving average costs, and total stock valuations.',
                'sensitive' => true,
            ],
            'reports_view' => [
                'label' => 'View inventory reports',
                'description' => 'Access inventory KPI dashboards and analytical reports.',
            ],
            'reports_export' => [
                'label' => 'Export inventory reports',
                'description' => 'Export inventory data to Excel, CSV, or PDF.',
            ],
        ]);
    }
}
