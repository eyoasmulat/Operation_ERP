<?php

use App\Http\Controllers\Inventory\AssignmentController;
use App\Http\Controllers\Inventory\InventoryCategoryController;
use App\Http\Controllers\Inventory\InventoryItemController;
use App\Http\Controllers\Inventory\MaintenanceController;
use App\Http\Controllers\Inventory\MaterialRequestController;
use App\Http\Controllers\Inventory\StockTransferController;
use App\Http\Controllers\Inventory\WarehouseController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Inventory Module Routes
|--------------------------------------------------------------------------
|
| The module has eight flat navigation areas. The items area is the unified
| stock register; the remaining areas are completed in later implementation
| steps. Removed areas (GRN, item types, units, serials, batches, stocktake,
| software licenses, dashboard and reports) intentionally have no routes.
|
*/

Route::prefix('inventory')->name('inventory.')->group(function (): void {
    Route::get('/', fn () => redirect()->route('inventory.items.index'));

    Route::prefix('items')->name('items.')->group(function (): void {
        Route::get('/', [InventoryItemController::class, 'index'])->name('index');
        Route::get('/create', [InventoryItemController::class, 'create'])->name('create');
        Route::get('/data', [InventoryItemController::class, 'data'])->name('data');
        Route::get('/list', [InventoryItemController::class, 'list'])->name('list');
        Route::get('/export', [InventoryItemController::class, 'export'])->name('export');
        Route::post('/', [InventoryItemController::class, 'store'])->name('store');
        Route::get('/{item}', [InventoryItemController::class, 'show'])->name('show');
        Route::get('/{item}/document', [InventoryItemController::class, 'document'])->name('document');
        Route::post('/{item}/stock-in', [InventoryItemController::class, 'stockIn'])->name('stock-in');
        Route::put('/{item}', [InventoryItemController::class, 'update'])->name('update');
        Route::delete('/{item}', [InventoryItemController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('categories')->name('categories.')->group(function (): void {
        Route::get('/', [InventoryCategoryController::class, 'index'])->name('index');
        Route::get('/data', [InventoryCategoryController::class, 'data'])->name('data');
        Route::post('/', [InventoryCategoryController::class, 'store'])->name('store');
        Route::put('/{category}', [InventoryCategoryController::class, 'update'])->name('update');
        Route::delete('/{category}', [InventoryCategoryController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('warehouses')->name('warehouses.')->group(function (): void {
        Route::get('/', [WarehouseController::class, 'index'])->name('index');
        Route::get('/create', [WarehouseController::class, 'create'])->name('create');
        Route::get('/data', [WarehouseController::class, 'data'])->name('data');
        Route::post('/', [WarehouseController::class, 'store'])->name('store');
        Route::get('/{warehouse}', [WarehouseController::class, 'show'])->name('show');
        Route::put('/{warehouse}', [WarehouseController::class, 'update'])->name('update');
    });

    Route::prefix('material-requests')->name('material-requests.')->group(function (): void {
        Route::get('/', [MaterialRequestController::class, 'index'])->name('index');
        Route::get('/create', [MaterialRequestController::class, 'create'])->name('create');
        Route::get('/data', [MaterialRequestController::class, 'data'])->name('data');
        Route::post('/', [MaterialRequestController::class, 'store'])->name('store');
        Route::get('/{materialRequest}', [MaterialRequestController::class, 'show'])->name('show');
        Route::post('/{materialRequest}/submit', [MaterialRequestController::class, 'submit'])->name('submit');
        Route::post('/{materialRequest}/approve', [MaterialRequestController::class, 'approve'])->name('approve');
        Route::post('/{materialRequest}/issue', [MaterialRequestController::class, 'issue'])->name('issue');
    });

    Route::prefix('transfers')->name('transfers.')->group(function (): void {
        Route::get('/', [StockTransferController::class, 'index'])->name('index');
        Route::get('/data', [StockTransferController::class, 'data'])->name('data');
        Route::post('/', [StockTransferController::class, 'store'])->name('store');
        Route::get('/{transfer}', [StockTransferController::class, 'show'])->name('show');
        Route::post('/{transfer}/dispatch', [StockTransferController::class, 'dispatch'])->name('dispatch');
        Route::post('/{transfer}/receive', [StockTransferController::class, 'receive'])->name('receive');
    });

    Route::prefix('assignments')->name('assignments.')->group(function (): void {
        Route::get('/', [AssignmentController::class, 'index'])->name('index');
        Route::get('/create', [AssignmentController::class, 'create'])->name('create');
        Route::get('/data', [AssignmentController::class, 'data'])->name('data');
        Route::get('/available-assets', [AssignmentController::class, 'availableItems'])->name('available-items');
        Route::post('/', [AssignmentController::class, 'assign'])->name('store');
        Route::get('/{assignment}', [AssignmentController::class, 'show'])->name('show');
        Route::post('/{assignment}/return', [AssignmentController::class, 'return'])->name('return');
        Route::get('/overdue', [AssignmentController::class, 'overdue'])->name('overdue');
    });

    Route::prefix('maintenance')->name('maintenance.')->group(function (): void {
        Route::get('/', [MaintenanceController::class, 'index'])->name('index');
        Route::get('/data', [MaintenanceController::class, 'data'])->name('data');
        Route::get('/create', [MaintenanceController::class, 'create'])->name('create');
        Route::post('/', [MaintenanceController::class, 'store'])->name('store');
        Route::get('/{maintenance}', [MaintenanceController::class, 'show'])->name('show');
        Route::put('/{maintenance}', [MaintenanceController::class, 'update'])->name('update');
        Route::delete('/{maintenance}', [MaintenanceController::class, 'destroy'])->name('destroy');
    });

    Route::get('/status-workflows', fn () => Inertia::render('inventory/workflows/index'))->name('workflows.index');
});
