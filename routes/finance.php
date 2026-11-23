<?php

use App\Http\Controllers\Finance\FinanceAccountController;
use App\Http\Controllers\Finance\FinanceCostCenterController;
use App\Http\Controllers\Finance\FinanceFiscalPeriodController;
use App\Http\Controllers\Finance\FinanceInvoiceController;
use App\Http\Controllers\Finance\FinanceTaxRateController;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceInvoice;
use App\Models\FinanceTaxRate;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('finance')->name('finance.')->group(function (): void {
    // Customer Invoices (AR)
    Route::prefix('invoices')->name('invoices.')->group(function (): void {
        Route::get('/', [FinanceInvoiceController::class, 'index'])
            ->can('viewAny', FinanceInvoice::class)
            ->name('index');
        Route::get('/data', [FinanceInvoiceController::class, 'data'])
            ->can('viewAny', FinanceInvoice::class)
            ->name('data');
        Route::get('/create', [FinanceInvoiceController::class, 'create'])
            ->can('create', FinanceInvoice::class)
            ->name('create');
        Route::post('/', [FinanceInvoiceController::class, 'store'])
            ->can('create', FinanceInvoice::class)
            ->name('store');
        Route::get('/{invoice}', [FinanceInvoiceController::class, 'show'])
            ->whereNumber('invoice')
            ->can('view', 'invoice')
            ->name('show');
        Route::get('/{invoice}/edit', [FinanceInvoiceController::class, 'edit'])
            ->whereNumber('invoice')
            ->can('update', 'invoice')
            ->name('edit');
        Route::put('/{invoice}', [FinanceInvoiceController::class, 'update'])
            ->whereNumber('invoice')
            ->can('update', 'invoice')
            ->name('update');
        Route::post('/{invoice}/send', [FinanceInvoiceController::class, 'send'])
            ->whereNumber('invoice')
            ->can('send', 'invoice')
            ->name('send');
        Route::post('/{invoice}/payments', [FinanceInvoiceController::class, 'recordPayment'])
            ->whereNumber('invoice')
            ->can('recordPayment', 'invoice')
            ->name('payments.store');
        Route::post('/{invoice}/void', [FinanceInvoiceController::class, 'void'])
            ->whereNumber('invoice')
            ->can('void', 'invoice')
            ->name('void');
    });

    // Chart of Accounts
    Route::prefix('accounts')->name('accounts.')->group(function (): void {
        Route::get('/', [FinanceAccountController::class, 'index'])
            ->can('viewAny', FinanceAccount::class)
            ->name('index');
        Route::get('/data', [FinanceAccountController::class, 'data'])
            ->can('viewAny', FinanceAccount::class)
            ->name('data');
        Route::post('/', [FinanceAccountController::class, 'store'])
            ->can('create', FinanceAccount::class)
            ->name('store');
        Route::put('/{account}', [FinanceAccountController::class, 'update'])
            ->whereNumber('account')
            ->can('update', 'account')
            ->name('update');
        Route::post('/{account}/deactivate', [FinanceAccountController::class, 'deactivate'])
            ->whereNumber('account')
            ->can('deactivate', 'account')
            ->name('deactivate');
        Route::post('/{account}/activate', [FinanceAccountController::class, 'activate'])
            ->whereNumber('account')
            ->can('deactivate', 'account')
            ->name('activate');
    });

    // Tax Rates
    Route::prefix('tax-rates')->name('tax-rates.')->group(function (): void {
        Route::get('/', [FinanceTaxRateController::class, 'index'])
            ->can('viewAny', FinanceTaxRate::class)
            ->name('index');
        Route::get('/data', [FinanceTaxRateController::class, 'data'])
            ->can('viewAny', FinanceTaxRate::class)
            ->name('data');
        Route::post('/', [FinanceTaxRateController::class, 'store'])
            ->can('create', FinanceTaxRate::class)
            ->name('store');
        Route::put('/{taxRate}', [FinanceTaxRateController::class, 'update'])
            ->whereNumber('taxRate')
            ->can('update', 'taxRate')
            ->name('update');
        Route::post('/{taxRate}/deactivate', [FinanceTaxRateController::class, 'deactivate'])
            ->whereNumber('taxRate')
            ->can('update', 'taxRate')
            ->name('deactivate');
        Route::post('/{taxRate}/activate', [FinanceTaxRateController::class, 'activate'])
            ->whereNumber('taxRate')
            ->can('update', 'taxRate')
            ->name('activate');
    });

    // Fiscal Periods
    Route::prefix('fiscal-periods')->name('fiscal-periods.')->group(function (): void {
        Route::get('/', [FinanceFiscalPeriodController::class, 'index'])
            ->can('viewAny', FinanceFiscalPeriod::class)
            ->name('index');
        Route::get('/data', [FinanceFiscalPeriodController::class, 'data'])
            ->can('viewAny', FinanceFiscalPeriod::class)
            ->name('data');
        Route::post('/', [FinanceFiscalPeriodController::class, 'store'])
            ->can('create', FinanceFiscalPeriod::class)
            ->name('store');
        Route::put('/{period}', [FinanceFiscalPeriodController::class, 'update'])
            ->whereNumber('period')
            ->can('update', 'period')
            ->name('update');
        Route::post('/{period}/close', [FinanceFiscalPeriodController::class, 'close'])
            ->whereNumber('period')
            ->can('update', 'period')
            ->name('close');
        Route::post('/{period}/reopen', [FinanceFiscalPeriodController::class, 'reopen'])
            ->whereNumber('period')
            ->can('update', 'period')
            ->name('reopen');
    });

    // Cost Centers
    Route::prefix('cost-centers')->name('cost-centers.')->group(function (): void {
        Route::get('/', [FinanceCostCenterController::class, 'index'])
            ->can('viewAny', FinanceCostCenter::class)
            ->name('index');
        Route::get('/data', [FinanceCostCenterController::class, 'data'])
            ->can('viewAny', FinanceCostCenter::class)
            ->name('data');
        Route::post('/', [FinanceCostCenterController::class, 'store'])
            ->can('create', FinanceCostCenter::class)
            ->name('store');
        Route::put('/{costCenter}', [FinanceCostCenterController::class, 'update'])
            ->whereNumber('costCenter')
            ->can('update', 'costCenter')
            ->name('update');
        Route::post('/{costCenter}/deactivate', [FinanceCostCenterController::class, 'deactivate'])
            ->whereNumber('costCenter')
            ->can('update', 'costCenter')
            ->name('deactivate');
        Route::post('/{costCenter}/activate', [FinanceCostCenterController::class, 'activate'])
            ->whereNumber('costCenter')
            ->can('update', 'costCenter')
            ->name('activate');
    });
});
