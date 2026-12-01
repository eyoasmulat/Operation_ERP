<?php

use App\Http\Controllers\Procurement\ProcurementOrderController;
use App\Http\Controllers\Procurement\ProcurementReceiptController;
use App\Http\Controllers\Procurement\ProcurementRequisitionController;
use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('procurement')->name('procurement.')->group(function (): void {
    // Purchase Requisitions (PR)
    Route::prefix('requisitions')->name('requisitions.')->group(function (): void {
        Route::get('/', [ProcurementRequisitionController::class, 'index'])
            ->can('viewAny', ProcurementRequisition::class)
            ->name('index');
        Route::get('/data', [ProcurementRequisitionController::class, 'data'])
            ->can('viewAny', ProcurementRequisition::class)
            ->name('data');
        Route::get('/export', [ProcurementRequisitionController::class, 'export'])
            ->can('viewAny', ProcurementRequisition::class)
            ->name('export');
        Route::get('/create', [ProcurementRequisitionController::class, 'create'])
            ->can('create', ProcurementRequisition::class)
            ->name('create');
        Route::post('/', [ProcurementRequisitionController::class, 'store'])
            ->can('create', ProcurementRequisition::class)
            ->name('store');
        Route::get('/{requisition}', [ProcurementRequisitionController::class, 'show'])
            ->whereNumber('requisition')
            ->can('view', 'requisition')
            ->name('show');
        Route::get('/{requisition}/edit', [ProcurementRequisitionController::class, 'edit'])
            ->whereNumber('requisition')
            ->can('update', 'requisition')
            ->name('edit');
        Route::put('/{requisition}', [ProcurementRequisitionController::class, 'update'])
            ->whereNumber('requisition')
            ->can('update', 'requisition')
            ->name('update');
        Route::post('/{requisition}/submit', [ProcurementRequisitionController::class, 'submit'])
            ->whereNumber('requisition')
            ->can('submit', 'requisition')
            ->name('submit');
        Route::post('/{requisition}/approve', [ProcurementRequisitionController::class, 'approve'])
            ->whereNumber('requisition')
            ->can('approve', 'requisition')
            ->name('approve');
        Route::post('/{requisition}/reject', [ProcurementRequisitionController::class, 'reject'])
            ->whereNumber('requisition')
            ->can('reject', 'requisition')
            ->name('reject');
        Route::post('/{requisition}/cancel', [ProcurementRequisitionController::class, 'cancel'])
            ->whereNumber('requisition')
            ->can('cancel', 'requisition')
            ->name('cancel');
        Route::post('/{requisition}/convert-to-order', [ProcurementRequisitionController::class, 'convertToOrder'])
            ->whereNumber('requisition')
            ->can('create', ProcurementOrder::class)
            ->name('convert-to-order');
    });

    // Purchase Orders (PO) & Goods/Service Receipts (GRN)
    Route::prefix('orders')->name('orders.')->group(function (): void {
        Route::get('/', [ProcurementOrderController::class, 'index'])
            ->can('viewAny', ProcurementOrder::class)
            ->name('index');
        Route::get('/data', [ProcurementOrderController::class, 'data'])
            ->can('viewAny', ProcurementOrder::class)
            ->name('data');
        Route::get('/export', [ProcurementOrderController::class, 'export'])
            ->can('viewAny', ProcurementOrder::class)
            ->name('export');
        Route::get('/create', [ProcurementOrderController::class, 'create'])
            ->can('create', ProcurementOrder::class)
            ->name('create');
        Route::post('/', [ProcurementOrderController::class, 'store'])
            ->can('create', ProcurementOrder::class)
            ->name('store');
        Route::get('/{order}', [ProcurementOrderController::class, 'show'])
            ->whereNumber('order')
            ->can('view', 'order')
            ->name('show');
        Route::get('/{order}/edit', [ProcurementOrderController::class, 'edit'])
            ->whereNumber('order')
            ->can('update', 'order')
            ->name('edit');
        Route::put('/{order}', [ProcurementOrderController::class, 'update'])
            ->whereNumber('order')
            ->can('update', 'order')
            ->name('update');
        Route::post('/{order}/issue', [ProcurementOrderController::class, 'issue'])
            ->whereNumber('order')
            ->can('issue', 'order')
            ->name('issue');
        Route::post('/{order}/receive', [ProcurementOrderController::class, 'receive'])
            ->whereNumber('order')
            ->can('receive', 'order')
            ->name('receive');
        Route::post('/{order}/cancel', [ProcurementOrderController::class, 'cancel'])
            ->whereNumber('order')
            ->can('cancel', 'order')
            ->name('cancel');
        Route::post('/{order}/convert-to-bill', [ProcurementOrderController::class, 'convertToBill'])
            ->whereNumber('order')
            ->can('convertToBill', 'order')
            ->name('convert-to-bill');
    });

    // Goods / Service Receipts (GRN Register)
    Route::prefix('receipts')->name('receipts.')->group(function (): void {
        Route::get('/', [ProcurementReceiptController::class, 'index'])
            ->can('viewAny', ProcurementOrder::class)
            ->name('index');
        Route::get('/data', [ProcurementReceiptController::class, 'data'])
            ->can('viewAny', ProcurementOrder::class)
            ->name('data');
        Route::get('/export', [ProcurementReceiptController::class, 'export'])
            ->can('viewAny', ProcurementOrder::class)
            ->name('export');
    });
});
