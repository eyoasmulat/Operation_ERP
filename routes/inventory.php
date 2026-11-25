<?php

use App\Http\Controllers\Inventory\BatchController;
use App\Http\Controllers\Inventory\GoodsReceiptController;
use App\Http\Controllers\Inventory\InventoryItemController;
use App\Http\Controllers\Inventory\MaterialRequestController;
use App\Http\Controllers\Inventory\SerialNumberController;
use App\Http\Controllers\Inventory\StocktakeController;
use App\Http\Controllers\Inventory\StockTransferController;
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
        Route::post('/', [InventoryItemController::class, 'store'])->name('store');
        Route::put('/{item}', [InventoryItemController::class, 'update'])->name('update');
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

    // 5. Stocktake & Physical Count Audits
    Route::prefix('stocktakes')->name('stocktakes.')->group(function (): void {
        Route::get('/', [StocktakeController::class, 'index'])->name('index');
        Route::get('/data', [StocktakeController::class, 'data'])->name('data');
        Route::post('/', [StocktakeController::class, 'store'])->name('store');
        Route::get('/{stocktake}', [StocktakeController::class, 'show'])->name('show');
        Route::post('/{stocktake}/counts', [StocktakeController::class, 'recordCounts'])->name('counts');
        Route::post('/{stocktake}/approve', [StocktakeController::class, 'approve'])->name('approve');
    });

    // 6. Serial Number Tracking
    Route::prefix('serials')->name('serials.')->group(function (): void {
        Route::get('/', [SerialNumberController::class, 'index'])->name('index');
        Route::get('/data', [SerialNumberController::class, 'data'])->name('data');
        Route::get('/{serial}', [SerialNumberController::class, 'show'])->name('show');
        Route::post('/{serial}/assign', [SerialNumberController::class, 'assign'])->name('assign');
        Route::post('/{serial}/return', [SerialNumberController::class, 'returnToStock'])->name('return');
        Route::post('/{serial}/dispose', [SerialNumberController::class, 'dispose'])->name('dispose');
    });

    // 7. Batches & Expiry Tracking
    Route::prefix('batches')->name('batches.')->group(function (): void {
        Route::get('/', [BatchController::class, 'index'])->name('index');
        Route::get('/data', [BatchController::class, 'data'])->name('data');
        Route::get('/expiring', [BatchController::class, 'expiring'])->name('expiring');
        Route::get('/expired', [BatchController::class, 'expired'])->name('expired');
        Route::get('/fefo/{item}/{warehouse}', [BatchController::class, 'fefo'])->name('fefo');
        Route::get('/{batch}', [BatchController::class, 'show'])->name('show');
    });

    // 8. Warehouses & Locations
    Route::prefix('warehouses')->name('warehouses.')->group(function (): void {
        Route::get('/', [WarehouseController::class, 'index'])->name('index');
        Route::get('/data', [WarehouseController::class, 'data'])->name('data');
        Route::post('/', [WarehouseController::class, 'store'])->name('store');
        Route::post('/{warehouse}/locations', [WarehouseController::class, 'storeLocation'])->name('locations.store');
    });
});
