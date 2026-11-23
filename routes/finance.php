<?php

use App\Http\Controllers\Finance\FinanceAccountController;
use App\Http\Controllers\Finance\FinanceCostCenterController;
use App\Http\Controllers\Finance\FinanceExpenseCategoryController;
use App\Http\Controllers\Finance\FinanceExpenseController;
use App\Http\Controllers\Finance\FinanceFiscalPeriodController;
use App\Http\Controllers\Finance\FinanceInvoiceController;
use App\Http\Controllers\Finance\FinanceJournalController;
use App\Http\Controllers\Finance\FinanceTaxRateController;
use App\Http\Controllers\Finance\FinanceTaxTypeController;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceExpense;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalEntry;
use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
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

    // Employee Expense Claims
    Route::prefix('expenses')->name('expenses.')->group(function (): void {
        Route::get('/', [FinanceExpenseController::class, 'index'])
            ->can('viewAny', FinanceExpense::class)
            ->name('index');
        Route::get('/data', [FinanceExpenseController::class, 'data'])
            ->can('viewAny', FinanceExpense::class)
            ->name('data');
        Route::get('/create', [FinanceExpenseController::class, 'create'])
            ->can('create', FinanceExpense::class)
            ->name('create');
        Route::post('/', [FinanceExpenseController::class, 'store'])
            ->can('create', FinanceExpense::class)
            ->name('store');
        Route::get('/{expense}', [FinanceExpenseController::class, 'show'])
            ->whereNumber('expense')
            ->can('view', 'expense')
            ->name('show');
        Route::get('/{expense}/receipt', [FinanceExpenseController::class, 'downloadReceipt'])
            ->whereNumber('expense')
            ->can('view', 'expense')
            ->name('receipt');
        Route::post('/{expense}/approve', [FinanceExpenseController::class, 'approve'])
            ->whereNumber('expense')
            ->can('approve', 'expense')
            ->name('approve');
        Route::post('/{expense}/reject', [FinanceExpenseController::class, 'reject'])
            ->whereNumber('expense')
            ->can('reject', 'expense')
            ->name('reject');
        Route::post('/{expense}/pay', [FinanceExpenseController::class, 'markPaid'])
            ->whereNumber('expense')
            ->can('pay', 'expense')
            ->name('pay');
    });

    // General Ledger & Reports (Read-Only)
    Route::prefix('journals')->name('journals.')->group(function (): void {
        Route::get('/', [FinanceJournalController::class, 'index'])
            ->can('viewAny', FinanceJournalEntry::class)
            ->name('index');
        Route::get('/data', [FinanceJournalController::class, 'data'])
            ->can('viewAny', FinanceJournalEntry::class)
            ->name('data');
        Route::get('/{journalEntry}', [FinanceJournalController::class, 'show'])
            ->whereNumber('journalEntry')
            ->can('view', 'journalEntry')
            ->name('show');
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

    // Tax Types
    Route::prefix('tax-types')->name('tax-types.')->group(function (): void {
        Route::get('/', [FinanceTaxTypeController::class, 'index'])
            ->can('viewAny', FinanceTaxType::class)
            ->name('index');
        Route::get('/data', [FinanceTaxTypeController::class, 'data'])
            ->can('viewAny', FinanceTaxType::class)
            ->name('data');
        Route::post('/', [FinanceTaxTypeController::class, 'store'])
            ->can('create', FinanceTaxType::class)
            ->name('store');
        Route::put('/{taxType}', [FinanceTaxTypeController::class, 'update'])
            ->whereNumber('taxType')
            ->can('update', 'taxType')
            ->name('update');
        Route::post('/{taxType}/deactivate', [FinanceTaxTypeController::class, 'deactivate'])
            ->whereNumber('taxType')
            ->can('update', 'taxType')
            ->name('deactivate');
        Route::post('/{taxType}/activate', [FinanceTaxTypeController::class, 'activate'])
            ->whereNumber('taxType')
            ->can('update', 'taxType')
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

    // Expense Categories
    Route::prefix('expense-categories')->name('expense-categories.')->group(function (): void {
        Route::get('/', [FinanceExpenseCategoryController::class, 'index'])
            ->can('viewAny', FinanceExpenseCategory::class)
            ->name('index');
        Route::get('/data', [FinanceExpenseCategoryController::class, 'data'])
            ->can('viewAny', FinanceExpenseCategory::class)
            ->name('data');
        Route::post('/', [FinanceExpenseCategoryController::class, 'store'])
            ->can('create', FinanceExpenseCategory::class)
            ->name('store');
        Route::put('/{expenseCategory}', [FinanceExpenseCategoryController::class, 'update'])
            ->whereNumber('expenseCategory')
            ->can('update', 'expenseCategory')
            ->name('update');
        Route::post('/{expenseCategory}/deactivate', [FinanceExpenseCategoryController::class, 'deactivate'])
            ->whereNumber('expenseCategory')
            ->can('update', 'expenseCategory')
            ->name('deactivate');
        Route::post('/{expenseCategory}/activate', [FinanceExpenseCategoryController::class, 'activate'])
            ->whereNumber('expenseCategory')
            ->can('update', 'expenseCategory')
            ->name('activate');
    });
});
