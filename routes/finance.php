<?php

use App\Http\Controllers\Finance\FinanceAccountController;
use App\Http\Controllers\Finance\FinanceBankAccountController;
use App\Http\Controllers\Finance\FinanceBillController;
use App\Http\Controllers\Finance\FinanceBudgetController;
use App\Http\Controllers\Finance\FinanceCashFlowController;
use App\Http\Controllers\Finance\FinanceCostCenterController;
use App\Http\Controllers\Finance\FinanceExpenseCategoryController;
use App\Http\Controllers\Finance\FinanceExpenseController;
use App\Http\Controllers\Finance\FinanceFiscalPeriodController;
use App\Http\Controllers\Finance\FinanceInvoiceController;
use App\Http\Controllers\Finance\FinanceJournalController;
use App\Http\Controllers\Finance\FinanceLegacyImportController;
use App\Http\Controllers\Finance\FinanceRecurringBillingController;
use App\Http\Controllers\Finance\FinanceRevenueTargetController;
use App\Http\Controllers\Finance\FinanceSetupController;
use App\Http\Controllers\Finance\FinanceTaxRateController;
use App\Http\Controllers\Finance\FinanceTaxRuleController;
use App\Http\Controllers\Finance\FinanceTaxTypeController;
use App\Http\Controllers\Finance\FinanceTenderController;
use App\Http\Controllers\Finance\FinanceTimeBillingController;
use App\Http\Controllers\Finance\FinanceVendorController;
use App\Http\Middleware\EnsureFinanceSetupComplete;
use App\Models\FinanceAccount;
use App\Models\FinanceBankAccount;
use App\Models\FinanceBill;
use App\Models\FinanceCostCenter;
use App\Models\FinanceExpense;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalEntry;
use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
use App\Models\FinanceVendor;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureFinanceSetupComplete::class])->prefix('finance')->name('finance.')->group(function (): void {
    // Finance setup checklist & one-click provisioning (always reachable:
    // this is where an unprovisioned install is sent by the guard). Viewing
    // the checklist is auth-only so every finance user can see what blocks
    // them; provisioning requires finance_settings.manage.
    Route::prefix('setup')->name('setup.')->group(function (): void {
        Route::get('/', [FinanceSetupController::class, 'index'])
            ->name('index');
        Route::post('/initialize', [FinanceSetupController::class, 'initialize'])
            ->middleware('can:finance_settings.manage')
            ->name('initialize');
    });

    // Customer Invoices (AR)
    Route::prefix('invoices')->name('invoices.')->group(function (): void {
        Route::get('/', [FinanceInvoiceController::class, 'index'])
            ->can('viewAny', FinanceInvoice::class)
            ->name('index');
        Route::get('/data', [FinanceInvoiceController::class, 'data'])
            ->can('viewAny', FinanceInvoice::class)
            ->name('data');
        Route::get('/export', [FinanceInvoiceController::class, 'export'])
            ->can('viewAny', FinanceInvoice::class)
            ->name('export');
        Route::get('/create', [FinanceInvoiceController::class, 'create'])
            ->can('create', FinanceInvoice::class)
            ->name('create');
        Route::post('/', [FinanceInvoiceController::class, 'store'])
            ->can('create', FinanceInvoice::class)
            ->name('store');
        Route::post('/generate-recurring', [FinanceInvoiceController::class, 'generateRecurring'])
            ->can('create', FinanceInvoice::class)
            ->name('generate-recurring');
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
        Route::post('/{invoice}/credit-notes', [FinanceInvoiceController::class, 'issueCreditNote'])
            ->whereNumber('invoice')
            ->can('issueCreditNote', 'invoice')
            ->name('credit-notes.store');
        Route::post('/{invoice}/void', [FinanceInvoiceController::class, 'void'])
            ->whereNumber('invoice')
            ->can('void', 'invoice')
            ->name('void');
    });

    // Recurring Billing & Subscriptions (AR)
    Route::prefix('recurring-billing')->name('recurring-billing.')->group(function (): void {
        Route::get('/', [FinanceRecurringBillingController::class, 'index'])
            ->can('viewAny', FinanceInvoice::class)
            ->name('index');
        Route::get('/data', [FinanceRecurringBillingController::class, 'data'])
            ->can('viewAny', FinanceInvoice::class)
            ->name('data');
        Route::get('/export', [FinanceRecurringBillingController::class, 'export'])
            ->can('viewAny', FinanceInvoice::class)
            ->name('export');
        Route::post('/generate', [FinanceRecurringBillingController::class, 'generate'])
            ->can('create', FinanceInvoice::class)
            ->name('generate');
        Route::post('/{service}/generate', [FinanceRecurringBillingController::class, 'generateSingle'])
            ->whereNumber('service')
            ->can('create', FinanceInvoice::class)
            ->name('generate-single');
        Route::post('/{service}/status', [FinanceRecurringBillingController::class, 'updateStatus'])
            ->whereNumber('service')
            ->middleware('can:finance_invoices.update')
            ->name('status');
    });

    // Project / Timesheet-to-Invoice Billing
    Route::prefix('time-billing')->name('time-billing.')->group(function (): void {
        Route::get('/', [FinanceTimeBillingController::class, 'index'])
            ->can('viewAny', FinanceInvoice::class)
            ->name('index');
        Route::post('/rates', [FinanceTimeBillingController::class, 'saveRate'])
            ->can('create', FinanceInvoice::class)
            ->name('rates.store');
        Route::post('/generate', [FinanceTimeBillingController::class, 'generate'])
            ->can('create', FinanceInvoice::class)
            ->name('generate');
    });

    // Vendors (AP)
    Route::prefix('vendors')->name('vendors.')->group(function (): void {
        Route::get('/', [FinanceVendorController::class, 'index'])
            ->can('viewAny', FinanceVendor::class)
            ->name('index');
        Route::get('/data', [FinanceVendorController::class, 'data'])
            ->can('viewAny', FinanceVendor::class)
            ->name('data');
        Route::get('/export', [FinanceVendorController::class, 'export'])
            ->can('viewAny', FinanceVendor::class)
            ->name('export');
        Route::post('/', [FinanceVendorController::class, 'store'])
            ->can('create', FinanceVendor::class)
            ->name('store');
        Route::put('/{vendor}', [FinanceVendorController::class, 'update'])
            ->whereNumber('vendor')
            ->can('update', 'vendor')
            ->name('update');
        Route::post('/{vendor}/deactivate', [FinanceVendorController::class, 'deactivate'])
            ->whereNumber('vendor')
            ->can('update', 'vendor')
            ->name('deactivate');
        Route::post('/{vendor}/activate', [FinanceVendorController::class, 'activate'])
            ->whereNumber('vendor')
            ->can('update', 'vendor')
            ->name('activate');
    });

    // Vendor Bills (AP)
    Route::prefix('bills')->name('bills.')->group(function (): void {
        Route::get('/', [FinanceBillController::class, 'index'])
            ->can('viewAny', FinanceBill::class)
            ->name('index');
        Route::get('/data', [FinanceBillController::class, 'data'])
            ->can('viewAny', FinanceBill::class)
            ->name('data');
        Route::get('/export', [FinanceBillController::class, 'export'])
            ->can('viewAny', FinanceBill::class)
            ->name('export');
        Route::get('/recurring-data', [FinanceBillController::class, 'recurringData'])
            ->can('viewAny', FinanceBill::class)
            ->name('recurring-data');
        Route::get('/recurring-export', [FinanceBillController::class, 'recurringExport'])
            ->can('viewAny', FinanceBill::class)
            ->name('recurring-export');
        Route::get('/create', [FinanceBillController::class, 'create'])
            ->can('create', FinanceBill::class)
            ->name('create');
        Route::post('/', [FinanceBillController::class, 'store'])
            ->can('create', FinanceBill::class)
            ->name('store');
        Route::post('/generate-recurring', [FinanceBillController::class, 'generateRecurring'])
            ->can('create', FinanceBill::class)
            ->name('generate-recurring');
        Route::post('/{bill}/toggle-recurring', [FinanceBillController::class, 'toggleRecurring'])
            ->whereNumber('bill')
            ->middleware('can:finance_payables.update')
            ->name('toggle-recurring');
        Route::get('/{bill}', [FinanceBillController::class, 'show'])
            ->whereNumber('bill')
            ->can('view', 'bill')
            ->name('show');
        Route::get('/{bill}/edit', [FinanceBillController::class, 'edit'])
            ->whereNumber('bill')
            ->can('update', 'bill')
            ->name('edit');
        Route::put('/{bill}', [FinanceBillController::class, 'update'])
            ->whereNumber('bill')
            ->can('update', 'bill')
            ->name('update');
        Route::post('/{bill}/post', [FinanceBillController::class, 'post'])
            ->whereNumber('bill')
            ->can('post', 'bill')
            ->name('post');
        Route::post('/{bill}/payments', [FinanceBillController::class, 'recordPayment'])
            ->whereNumber('bill')
            ->can('recordPayment', 'bill')
            ->name('payments.store');
        Route::post('/{bill}/void', [FinanceBillController::class, 'void'])
            ->whereNumber('bill')
            ->can('void', 'bill')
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
        Route::get('/export', [FinanceExpenseController::class, 'export'])
            ->can('viewAny', FinanceExpense::class)
            ->name('export');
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

    // Cash Flow (Money In vs. Money Out)
    Route::prefix('cash-flow')->name('cash-flow.')->group(function (): void {
        Route::get('/', [FinanceCashFlowController::class, 'index'])
            ->can('viewAny', FinanceJournalEntry::class)
            ->name('index');
        Route::get('/summary', [FinanceCashFlowController::class, 'summary'])
            ->can('viewAny', FinanceJournalEntry::class)
            ->name('summary');
        Route::get('/data', [FinanceCashFlowController::class, 'data'])
            ->can('viewAny', FinanceJournalEntry::class)
            ->name('data');
        Route::get('/export', [FinanceCashFlowController::class, 'export'])
            ->can('viewAny', FinanceJournalEntry::class)
            ->name('export');
    });

    // General Ledger & Reports (Read-Only)
    Route::prefix('journals')->name('journals.')->group(function (): void {
        Route::get('/', [FinanceJournalController::class, 'index'])
            ->can('viewAny', FinanceJournalEntry::class)
            ->name('index');
        Route::get('/data', [FinanceJournalController::class, 'data'])
            ->can('viewAny', FinanceJournalEntry::class)
            ->name('data');
        Route::get('/export', [FinanceJournalController::class, 'export'])
            ->can('viewAny', FinanceJournalEntry::class)
            ->name('export');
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
        Route::get('/{period}/close-review', [FinanceFiscalPeriodController::class, 'closeReview'])
            ->whereNumber('period')
            ->can('viewAny', FinanceFiscalPeriod::class)
            ->name('close-review');
        Route::get('/{period}/tax-summary', [FinanceFiscalPeriodController::class, 'taxSummary'])
            ->whereNumber('period')
            ->can('viewAny', FinanceFiscalPeriod::class)
            ->name('tax-summary');
        Route::post('/years', [FinanceFiscalPeriodController::class, 'storeYear'])
            ->can('create', FinanceFiscalPeriod::class)
            ->name('years.store');
        Route::post('/years/{year}/close', [FinanceFiscalPeriodController::class, 'closeYear'])
            ->whereNumber('year')
            ->can('create', FinanceFiscalPeriod::class)
            ->name('years.close');
        Route::post('/years/{year}/reopen', [FinanceFiscalPeriodController::class, 'reopenYear'])
            ->whereNumber('year')
            ->can('create', FinanceFiscalPeriod::class)
            ->name('years.reopen');
        Route::get('/years/{year}/budgets', [FinanceFiscalPeriodController::class, 'yearBudgets'])
            ->whereNumber('year')
            ->can('viewAny', FinanceFiscalPeriod::class)
            ->name('years.budgets.index');
        Route::put('/years/{year}/budgets', [FinanceFiscalPeriodController::class, 'updateYearBudgets'])
            ->whereNumber('year')
            ->can('create', FinanceFiscalPeriod::class)
            ->name('years.budgets.update');
        Route::post('/years/{year}/budgets/copy-previous', [FinanceFiscalPeriodController::class, 'copyPreviousYearBudgets'])
            ->whereNumber('year')
            ->can('create', FinanceFiscalPeriod::class)
            ->name('years.budgets.copy-previous');
    });

    // Posted Budgets (Dynamic Duration & Immutable Once Posted)
    Route::prefix('budgets')->name('budgets.')->group(function (): void {
        Route::get('/', [FinanceBudgetController::class, 'index'])
            ->middleware('can:finance_settings.view')
            ->name('index');
        Route::get('/data', [FinanceBudgetController::class, 'data'])
            ->middleware('can:finance_settings.view')
            ->name('data');
        Route::get('/export', [FinanceBudgetController::class, 'export'])
            ->middleware('can:finance_settings.view')
            ->name('export');
        Route::get('/create', [FinanceBudgetController::class, 'create'])
            ->middleware('can:finance_settings.manage')
            ->name('create');
        Route::post('/', [FinanceBudgetController::class, 'store'])
            ->middleware('can:finance_settings.manage')
            ->name('store');
        Route::get('/{budget}', [FinanceBudgetController::class, 'show'])
            ->whereNumber('budget')
            ->middleware('can:finance_settings.view')
            ->name('show');
        Route::get('/{budget}/edit', [FinanceBudgetController::class, 'edit'])
            ->whereNumber('budget')
            ->middleware('can:finance_settings.manage')
            ->name('edit');
        Route::put('/{budget}', [FinanceBudgetController::class, 'update'])
            ->whereNumber('budget')
            ->middleware('can:finance_settings.manage')
            ->name('update');
        Route::post('/{budget}/post', [FinanceBudgetController::class, 'post'])
            ->whereNumber('budget')
            ->middleware('can:finance_settings.manage')
            ->name('post');
        Route::delete('/{budget}', [FinanceBudgetController::class, 'destroy'])
            ->whereNumber('budget')
            ->middleware('can:finance_settings.manage')
            ->name('destroy');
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

    // Bank Accounts & Reconciliation
    Route::prefix('bank-accounts')->name('bank-accounts.')->group(function (): void {
        Route::get('/', [FinanceBankAccountController::class, 'index'])
            ->can('viewAny', FinanceBankAccount::class)
            ->name('index');
        Route::post('/', [FinanceBankAccountController::class, 'store'])
            ->can('create', FinanceBankAccount::class)
            ->name('store');
        Route::put('/{bankAccount}', [FinanceBankAccountController::class, 'update'])
            ->whereNumber('bankAccount')
            ->can('update', 'bankAccount')
            ->name('update');
        Route::post('/{bankAccount}/deactivate', [FinanceBankAccountController::class, 'deactivate'])
            ->whereNumber('bankAccount')
            ->can('update', 'bankAccount')
            ->name('deactivate');
        Route::post('/{bankAccount}/activate', [FinanceBankAccountController::class, 'activate'])
            ->whereNumber('bankAccount')
            ->can('update', 'bankAccount')
            ->name('activate');
        Route::post('/{bankAccount}/reconcile', [FinanceBankAccountController::class, 'startReconciliation'])
            ->whereNumber('bankAccount')
            ->can('reconcile', 'bankAccount')
            ->name('reconcile');
        Route::get('/{bankAccount}/history', [FinanceBankAccountController::class, 'history'])
            ->whereNumber('bankAccount')
            ->can('view', 'bankAccount')
            ->name('history');
        Route::get('/{bankAccount}/history/data', [FinanceBankAccountController::class, 'historyData'])
            ->whereNumber('bankAccount')
            ->can('view', 'bankAccount')
            ->name('history.data');
    });

    Route::prefix('reconciliations')->name('reconciliations.')->group(function (): void {
        Route::get('/{reconciliation}', [FinanceBankAccountController::class, 'showReconciliation'])
            ->whereNumber('reconciliation')
            ->can('viewAny', FinanceBankAccount::class)
            ->name('show');
        Route::post('/{reconciliation}', [FinanceBankAccountController::class, 'saveReconciliation'])
            ->whereNumber('reconciliation')
            ->can('create', FinanceBankAccount::class)
            ->name('save');
        Route::delete('/{reconciliation}', [FinanceBankAccountController::class, 'destroyReconciliation'])
            ->whereNumber('reconciliation')
            ->can('create', FinanceBankAccount::class)
            ->name('destroy');
    });

    // Won Tenders (Tender-Based Revenue Inputs)
    Route::prefix('tenders')->name('tenders.')->group(function (): void {
        Route::get('/', [FinanceTenderController::class, 'index'])
            ->middleware('can:finance_tenders.view')
            ->name('index');
        Route::get('/create', [FinanceTenderController::class, 'create'])
            ->middleware('can:finance_tenders.create')
            ->name('create');
        Route::post('/', [FinanceTenderController::class, 'store'])
            ->middleware('can:finance_tenders.create')
            ->name('store');
    });

    // Dynamic Team Revenue Targets & Scorecard
    Route::prefix('revenue-targets')->name('revenue-targets.')->group(function (): void {
        Route::get('/', [FinanceRevenueTargetController::class, 'index'])
            ->middleware('can:finance_settings.view')
            ->name('index');
        Route::get('/create', [FinanceRevenueTargetController::class, 'create'])
            ->middleware('can:finance_settings.manage')
            ->name('create');
        Route::post('/', [FinanceRevenueTargetController::class, 'store'])
            ->middleware('can:finance_settings.manage')
            ->name('store');
        Route::get('/{target}', [FinanceRevenueTargetController::class, 'show'])
            ->whereNumber('target')
            ->middleware('can:finance_settings.view')
            ->name('show');
        Route::get('/{target}/edit', [FinanceRevenueTargetController::class, 'edit'])
            ->whereNumber('target')
            ->middleware('can:finance_settings.manage')
            ->name('edit');
        Route::put('/{target}', [FinanceRevenueTargetController::class, 'update'])
            ->whereNumber('target')
            ->middleware('can:finance_settings.manage')
            ->name('update');
        Route::post('/{target}/post', [FinanceRevenueTargetController::class, 'post'])
            ->whereNumber('target')
            ->middleware('can:finance_settings.manage')
            ->name('post');
        Route::delete('/{target}', [FinanceRevenueTargetController::class, 'destroy'])
            ->whereNumber('target')
            ->middleware('can:finance_settings.manage')
            ->name('destroy');
    });

    // Dynamic Effective-Dated Tax Rules & Exact GL Tax Position
    Route::prefix('tax-rules')->name('tax-rules.')->group(function (): void {
        Route::get('/', [FinanceTaxRuleController::class, 'index'])
            ->middleware('can:finance_settings.view')
            ->name('index');
        Route::post('/', [FinanceTaxRuleController::class, 'store'])
            ->middleware('can:finance_settings.manage')
            ->name('store');
        Route::put('/{rule}', [FinanceTaxRuleController::class, 'update'])
            ->whereNumber('rule')
            ->middleware('can:finance_settings.manage')
            ->name('update');
        Route::post('/{rule}/toggle', [FinanceTaxRuleController::class, 'toggleActive'])
            ->whereNumber('rule')
            ->middleware('can:finance_settings.manage')
            ->name('toggle');
    });

    // Legacy System Cutover & Bulk Spreadsheet Import Center
    Route::prefix('migration-import')->name('migration-import.')->group(function (): void {
        Route::get('/', [FinanceLegacyImportController::class, 'index'])
            ->middleware('can:finance_settings.view')
            ->name('index');
        Route::get('/template/{type}', [FinanceLegacyImportController::class, 'template'])
            ->middleware('can:finance_settings.view')
            ->name('template');
        Route::post('/legacy-tax-baseline', [FinanceLegacyImportController::class, 'updateTaxBaseline'])
            ->middleware('can:finance_settings.manage')
            ->name('tax-baseline.update');
        Route::post('/preview', [FinanceLegacyImportController::class, 'preview'])
            ->middleware('can:finance_settings.manage')
            ->name('preview');
        Route::post('/{batch}/commit', [FinanceLegacyImportController::class, 'commit'])
            ->whereNumber('batch')
            ->middleware('can:finance_settings.manage')
            ->name('commit');
        Route::delete('/{batch}', [FinanceLegacyImportController::class, 'cancel'])
            ->whereNumber('batch')
            ->middleware('can:finance_settings.manage')
            ->name('cancel');
    });
});
