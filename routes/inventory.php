<?php

use App\Http\Controllers\Inventory\AssetAssignmentController;
use App\Http\Controllers\Inventory\AssetController;
use App\Http\Controllers\Inventory\AssetMaintenanceController;
use App\Http\Controllers\Inventory\BatchController;
use App\Http\Controllers\Inventory\GoodsReceiptController;
use App\Http\Controllers\Inventory\InventoryCategoryController;
use App\Http\Controllers\Inventory\InventoryItemController;
use App\Http\Controllers\Inventory\InventoryItemTypeController;
use App\Http\Controllers\Inventory\MaterialRequestController;
use App\Http\Controllers\Inventory\SerialNumberController;
use App\Http\Controllers\Inventory\SoftwareLicenseController;
use App\Http\Controllers\Inventory\StockTransferController;
use App\Http\Controllers\Inventory\UnitController;
use App\Http\Controllers\Inventory\WarehouseController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Inventory Module Routes
|--------------------------------------------------------------------------
*/

Route::prefix('inventory')->name('inventory.')->group(function (): void {

    Route::get('/', fn () => redirect()->route('inventory.items.index'));

    // 1. Items & Catalog
    Route::prefix('items')->name('items.')->group(function (): void {
        Route::get('/', [InventoryItemController::class, 'index'])->name('index');
        Route::get('/data', [InventoryItemController::class, 'data'])->name('data');
        Route::get('/list', [InventoryItemController::class, 'list'])->name('list');
        Route::get('/create', [InventoryItemController::class, 'create'])->name('create');
        Route::post('/', [InventoryItemController::class, 'store'])->name('store');
        Route::get('/{item}', [InventoryItemController::class, 'show'])->name('show');
        Route::post('/{item}', [InventoryItemController::class, 'update'])->name('update.post');
        Route::put('/{item}', [InventoryItemController::class, 'update'])->name('update');
        Route::delete('/{item}', [InventoryItemController::class, 'destroy'])->name('destroy');
    });

    // Categories
    Route::prefix('categories')->name('categories.')->group(function (): void {
        Route::get('/', [InventoryCategoryController::class, 'index'])->name('index');
        Route::get('/data', [InventoryCategoryController::class, 'data'])->name('data');
        Route::post('/', [InventoryCategoryController::class, 'store'])->name('store');
        Route::put('/{category}', [InventoryCategoryController::class, 'update'])->name('update');
        Route::delete('/{category}', [InventoryCategoryController::class, 'destroy'])->name('destroy');
    });

    // Item Types
    Route::prefix('item-types')->name('item-types.')->group(function (): void {
        Route::get('/', [InventoryItemTypeController::class, 'index'])->name('index');
        Route::get('/data', [InventoryItemTypeController::class, 'data'])->name('data');
        Route::post('/', [InventoryItemTypeController::class, 'store'])->name('store');
        Route::put('/{itemType}', [InventoryItemTypeController::class, 'update'])->name('update');
        Route::delete('/{itemType}', [InventoryItemTypeController::class, 'destroy'])->name('destroy');
    });

    // Units of Measure
    Route::prefix('units')->name('units.')->group(function (): void {
        Route::get('/', [UnitController::class, 'index'])->name('index');
        Route::get('/data', [UnitController::class, 'data'])->name('data');
        Route::get('/list', [UnitController::class, 'list'])->name('list');
        Route::post('/', [UnitController::class, 'store'])->name('store');
        Route::get('/{unit}', [UnitController::class, 'show'])->name('show');
        Route::put('/{unit}', [UnitController::class, 'update'])->name('update');
        Route::delete('/{unit}', [UnitController::class, 'destroy'])->name('destroy');
    });

    // 2. Goods Receipts (GRN)
    Route::prefix('goods-receipts')->name('goods-receipts.')->group(function (): void {
        Route::get('/', [GoodsReceiptController::class, 'index'])->name('index');
        Route::get('/data', [GoodsReceiptController::class, 'data'])->name('data');
        Route::post('/', [GoodsReceiptController::class, 'store'])->name('store');
        Route::get('/{goodsReceipt}', [GoodsReceiptController::class, 'show'])->name('show');
        Route::post('/{goodsReceipt}/post', [GoodsReceiptController::class, 'post'])->name('post');
    });

    // 3. Material Requests (Projects & Tickets)
    Route::prefix('material-requests')->name('material-requests.')->group(function (): void {
        Route::get('/', [MaterialRequestController::class, 'index'])->name('index');
        Route::get('/data', [MaterialRequestController::class, 'data'])->name('data');
        Route::post('/', [MaterialRequestController::class, 'store'])->name('store');
        Route::get('/{materialRequest}', [MaterialRequestController::class, 'show'])->name('show');
        Route::post('/{materialRequest}/submit', [MaterialRequestController::class, 'submit'])->name('submit');
        Route::post('/{materialRequest}/approve', [MaterialRequestController::class, 'approve'])->name('approve');
        Route::post('/{materialRequest}/issue', [MaterialRequestController::class, 'issue'])->name('issue');
    });

    // 4. Inter-Warehouse Transfers
    Route::prefix('transfers')->name('transfers.')->group(function (): void {
        Route::get('/', [StockTransferController::class, 'index'])->name('index');
        Route::get('/data', [StockTransferController::class, 'data'])->name('data');
        Route::post('/', [StockTransferController::class, 'store'])->name('store');
        Route::get('/{transfer}', [StockTransferController::class, 'show'])->name('show');
        Route::post('/{transfer}/dispatch', [StockTransferController::class, 'dispatch'])->name('dispatch');
        Route::post('/{transfer}/receive', [StockTransferController::class, 'receive'])->name('receive');
    });

    // 5. Serial Number Tracking
    Route::prefix('serials')->name('serials.')->group(function (): void {
        Route::get('/', [SerialNumberController::class, 'index'])->name('index');
        Route::get('/data', [SerialNumberController::class, 'data'])->name('data');
        Route::get('/{serial}', [SerialNumberController::class, 'show'])->name('show');
        Route::post('/{serial}/assign', [SerialNumberController::class, 'assign'])->name('assign');
        Route::post('/{serial}/return', [SerialNumberController::class, 'returnToStock'])->name('return');
        Route::post('/{serial}/dispose', [SerialNumberController::class, 'dispose'])->name('dispose');
    });

    // 6. Batches & Expiry Tracking
    Route::prefix('batches')->name('batches.')->group(function (): void {
        Route::get('/', [BatchController::class, 'index'])->name('index');
        Route::get('/data', [BatchController::class, 'data'])->name('data');
        Route::get('/expiring', [BatchController::class, 'expiring'])->name('expiring');
        Route::get('/expired', [BatchController::class, 'expired'])->name('expired');
        Route::get('/fefo/{item}/{warehouse}', [BatchController::class, 'fefo'])->name('fefo');
        Route::get('/{batch}', [BatchController::class, 'show'])->name('show');
    });

    // 7. Warehouses & Locations
    Route::prefix('warehouses')->name('warehouses.')->group(function (): void {
        Route::get('/', [WarehouseController::class, 'index'])->name('index');
        Route::get('/data', [WarehouseController::class, 'data'])->name('data');
        Route::post('/', [WarehouseController::class, 'store'])->name('store');
        Route::get('/{warehouse}', [WarehouseController::class, 'show'])->name('show');
        Route::put('/{warehouse}', [WarehouseController::class, 'update'])->name('update');
        Route::post('/{warehouse}/locations', [WarehouseController::class, 'storeLocation'])->name('locations.store');
    });

    // 9. IT Assets
    Route::prefix('assets')->name('assets.')->group(function (): void {
        Route::get('/', [AssetController::class, 'index'])->name('index');
        Route::get('/data', [AssetController::class, 'data'])->name('data');
        Route::get('/create', [AssetController::class, 'create'])->name('create');
        Route::get('/available-items', [AssetController::class, 'availableItems'])->name('available-items');
        Route::get('/item-details', [AssetController::class, 'itemDetails'])->name('item-details');
        Route::post('/', [AssetController::class, 'store'])->name('store');
        Route::get('/{asset}', [AssetController::class, 'show'])->name('show');
        Route::post('/{asset}', [AssetController::class, 'update'])->name('update.post');
        Route::put('/{asset}', [AssetController::class, 'update'])->name('update');
        Route::delete('/{asset}', [AssetController::class, 'destroy'])->name('destroy');
    });

    // 10. Asset Assignments
    Route::prefix('asset-assignments')->name('asset-assignments.')->group(function (): void {
        Route::get('/', [AssetAssignmentController::class, 'index'])->name('index');
        Route::get('/data', [AssetAssignmentController::class, 'data'])->name('data');
        Route::get('/available-assets', [AssetAssignmentController::class, 'availableAssets'])->name('available-assets');
        Route::post('/', [AssetAssignmentController::class, 'assign'])->name('store');
        Route::post('/assign', [AssetAssignmentController::class, 'assign'])->name('assign');
        Route::get('/{assignment}', [AssetAssignmentController::class, 'show'])->name('show');
        Route::post('/{assignment}/return', [AssetAssignmentController::class, 'return'])->name('return');
        Route::get('/overdue', [AssetAssignmentController::class, 'overdue'])->name('overdue');
        Route::get('/asset/{asset}/history', [AssetAssignmentController::class, 'assetHistory'])->name('asset-history');
        Route::get('/employee/{employee}', [AssetAssignmentController::class, 'employeeAssets'])->name('employee-assets');
    });

    // 11. Asset Maintenance & Repair
    Route::prefix('maintenance')->name('maintenance.')->group(function (): void {
        Route::get('/', [AssetMaintenanceController::class, 'index'])->name('index');
        Route::get('/data', [AssetMaintenanceController::class, 'data'])->name('data');
        Route::get('/create', [AssetMaintenanceController::class, 'create'])->name('create');
        Route::post('/', [AssetMaintenanceController::class, 'store'])->name('store');
        Route::get('/{maintenance}', [AssetMaintenanceController::class, 'show'])->name('show');
        Route::put('/{maintenance}', [AssetMaintenanceController::class, 'update'])->name('update');
        Route::delete('/{maintenance}', [AssetMaintenanceController::class, 'destroy'])->name('destroy');
        Route::get('/asset/{asset}/history', [AssetMaintenanceController::class, 'assetHistory'])->name('asset-history');
    });

    // 12. Software Licenses
    Route::prefix('software-licenses')->name('software-licenses.')->group(function (): void {
        Route::get('/', [SoftwareLicenseController::class, 'index'])->name('index');
        Route::get('/data', [SoftwareLicenseController::class, 'data'])->name('data');
        Route::get('/create', [SoftwareLicenseController::class, 'create'])->name('create');
        Route::post('/', [SoftwareLicenseController::class, 'store'])->name('store');
        Route::get('/expiring', [SoftwareLicenseController::class, 'expiring'])->name('expiring');
        Route::get('/{license}', [SoftwareLicenseController::class, 'show'])->name('show');
        Route::post('/{license}', [SoftwareLicenseController::class, 'update'])->name('update.post');
        Route::put('/{license}', [SoftwareLicenseController::class, 'update'])->name('update');
        Route::post('/{license}/assign', [SoftwareLicenseController::class, 'assignSeat'])->name('assign-seat');
        Route::post('/assignments/{assignment}/revoke', [SoftwareLicenseController::class, 'revokeSeat'])->name('revoke-seat');
    });
});
