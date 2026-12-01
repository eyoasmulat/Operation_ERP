<?php

use App\Http\Controllers\Inventory\AssignmentController;
use App\Http\Controllers\Inventory\InventoryAdjustmentController;
use App\Http\Controllers\Inventory\InventoryCategoryController;
use App\Http\Controllers\Inventory\InventoryConfigController;
use App\Http\Controllers\Inventory\InventoryItemController;
use App\Http\Controllers\Inventory\InventoryLedgerController;
use App\Http\Controllers\Inventory\InventoryReservationController;
use App\Http\Controllers\Inventory\MaterialRequestController;
use App\Http\Controllers\Inventory\StockTransferController;
use App\Http\Controllers\Inventory\WarehouseController;
use App\Http\Controllers\Procurement\ProcurementReceiptController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Inventory Module Routes
|--------------------------------------------------------------------------
|
| The module has eight flat navigation areas. The items area is the unified
| stock register; the remaining areas are completed in later implementation
| steps. Removed areas (item types, units, serials, batches, stocktake,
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

    Route::get('/status-workflows', fn () => Inertia::render('inventory/workflows/index'))->name('workflows.index');

    // Goods / Service Receipts (GRN Register)
    Route::middleware(['auth', 'verified'])->prefix('receipts')->name('receipts.')->group(function (): void {
        Route::get('/', [ProcurementReceiptController::class, 'index'])->name('index');
        Route::get('/data', [ProcurementReceiptController::class, 'data'])->name('data');
        Route::get('/export', [ProcurementReceiptController::class, 'export'])->name('export');
    });

    Route::middleware(['auth', 'verified'])->group(function (): void {
        Route::prefix('stock-in')->name('stock-in.')->group(function (): void {
            Route::get('/', [InventoryLedgerController::class, 'stockInIndex'])->name('index');
            Route::get('/data', [InventoryLedgerController::class, 'stockInData'])->name('data');
            Route::get('/create', [InventoryLedgerController::class, 'stockInCreate'])->name('create');
            Route::post('/', [InventoryLedgerController::class, 'stockInStore'])->name('store');
        });

        Route::prefix('stock-out')->name('stock-out.')->group(function (): void {
            Route::get('/', [InventoryLedgerController::class, 'stockOutIndex'])->name('index');
            Route::get('/data', [InventoryLedgerController::class, 'stockOutData'])->name('data');
            Route::get('/create', [InventoryLedgerController::class, 'stockOutCreate'])->name('create');
            Route::post('/', [InventoryLedgerController::class, 'stockOutStore'])->name('store');
        });

        Route::prefix('adjustments')->name('adjustments.')->group(function (): void {
            Route::get('/', [InventoryAdjustmentController::class, 'index'])->name('index');
            Route::get('/data', [InventoryAdjustmentController::class, 'data'])->name('data');
            Route::get('/create', [InventoryAdjustmentController::class, 'create'])->name('create');
            Route::post('/', [InventoryAdjustmentController::class, 'store'])->name('store');
        });

        Route::prefix('stock-levels')->name('stock-levels.')->group(function (): void {
            Route::get('/', [InventoryLedgerController::class, 'stockLevelsIndex'])->name('index');
            Route::get('/data', [InventoryLedgerController::class, 'stockLevelsData'])->name('data');
        });

        Route::prefix('stock-card')->name('stock-card.')->group(function (): void {
            Route::get('/', [InventoryLedgerController::class, 'stockCardIndex'])->name('index');
            Route::get('/data', [InventoryLedgerController::class, 'stockCardData'])->name('data');
        });

        Route::prefix('movements')->name('movements.')->group(function (): void {
            Route::get('/', [InventoryLedgerController::class, 'movementsIndex'])->name('index');
            Route::get('/data', [InventoryLedgerController::class, 'movementsData'])->name('data');
        });

        Route::prefix('replenishment')->name('replenishment.')->group(function (): void {
            Route::get('/', [InventoryLedgerController::class, 'replenishmentIndex'])->name('index');
            Route::get('/data', [InventoryLedgerController::class, 'replenishmentData'])->name('data');
        });

        Route::prefix('reservations')->name('reservations.')->group(function (): void {
            Route::get('/', [InventoryReservationController::class, 'index'])->name('index');
            Route::get('/data', [InventoryReservationController::class, 'data'])->name('data');
            Route::get('/create', [InventoryReservationController::class, 'create'])->name('create');
            Route::post('/', [InventoryReservationController::class, 'store'])->name('store');
            Route::post('/{reservation}/release', [InventoryReservationController::class, 'release'])->name('release');
        });

        Route::prefix('material-types')->name('material-types.')->group(function (): void {
            Route::get('/', [InventoryConfigController::class, 'materialTypesIndex'])->name('index');
            Route::get('/data', [InventoryConfigController::class, 'materialTypesData'])->name('data');
            Route::get('/create', [InventoryConfigController::class, 'materialTypesCreate'])->name('create');
            Route::post('/', [InventoryConfigController::class, 'materialTypesStore'])->name('store');
            Route::get('/{materialType}/edit', [InventoryConfigController::class, 'materialTypesEdit'])->name('edit');
            Route::put('/{materialType}', [InventoryConfigController::class, 'materialTypesUpdate'])->name('update');
            Route::delete('/{materialType}', [InventoryConfigController::class, 'materialTypesDestroy'])->name('destroy');
        });

        Route::prefix('configuration')->name('configuration.')->group(function (): void {
            Route::get('/', [InventoryConfigController::class, 'configIndex'])->name('index');
            Route::post('/units', [InventoryConfigController::class, 'storeUnit'])->name('units.store');
            Route::delete('/units/{unit}', [InventoryConfigController::class, 'destroyUnit'])->name('units.destroy');
            Route::post('/reasons', [InventoryConfigController::class, 'storeReason'])->name('reasons.store');
            Route::delete('/reasons/{reason}', [InventoryConfigController::class, 'destroyReason'])->name('reasons.destroy');
        });
    });
});
