<?php

use App\Http\Controllers\Inventory\GoodsReceiptController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Inventory Module Routes
|--------------------------------------------------------------------------
*/

Route::prefix('inventory')->name('inventory.')->group(function (): void {
    // Goods Receipts (GRN)
    Route::prefix('goods-receipts')->name('goods-receipts.')->group(function (): void {
        Route::get('/', [GoodsReceiptController::class, 'index'])->name('index');
        Route::post('/', [GoodsReceiptController::class, 'store'])->name('store');
        Route::get('/{goodsReceipt}', [GoodsReceiptController::class, 'show'])->name('show');
        Route::post('/{goodsReceipt}/post', [GoodsReceiptController::class, 'post'])->name('post');
    });
});
