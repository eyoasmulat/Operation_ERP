<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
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
use App\Policies\Finance\FinanceAccountPolicy;
use App\Policies\Finance\FinanceBankAccountPolicy;
use App\Policies\Finance\FinanceBillPolicy;
use App\Policies\Finance\FinanceCostCenterPolicy;
use App\Policies\Finance\FinanceExpenseCategoryPolicy;
use App\Policies\Finance\FinanceExpensePolicy;
use App\Policies\Finance\FinanceFiscalPeriodPolicy;
use App\Policies\Finance\FinanceInvoicePolicy;
use App\Policies\Finance\FinanceJournalEntryPolicy;
use App\Policies\Finance\FinanceTaxRatePolicy;
use App\Policies\Finance\FinanceTaxTypePolicy;
use App\Policies\Finance\FinanceVendorPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Registers finance module permissions and policies. Run `php artisan permissions:sync` after deploy. */
class FinanceServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('finance_accounts', [
            'view' => 'View the Chart of Accounts',
            'create' => 'Create accounts in the Chart of Accounts',
            'update' => 'Edit account details',
            'deactivate' => 'Activate or deactivate non-system accounts',
        ]);

        $registry->module('finance_settings', [
            'view' => 'View tax rates, fiscal periods, and cost centers',
            'manage' => 'Create, edit, and close/deactivate tax rates, fiscal periods, and cost centers',
        ]);

        $registry->module('finance_invoices', [
            'view' => 'View customer invoices and payment records',
            'create' => 'Create draft customer invoices',
            'update' => 'Edit draft customer invoices',
            'send' => 'Issue/send customer invoices and post to the ledger',
            'record_payment' => 'Record customer payments against invoices',
            'void' => 'Void issued invoices and reverse ledger entries',
            'export' => 'Export customer invoices',
        ]);

        $registry->module('finance_expenses', [
            'view' => 'View employee expense claims',
            'create' => 'Submit employee expense claims',
            'update' => 'Edit draft expense claims',
            'approve' => 'Approve submitted expense claims',
            'reject' => 'Reject submitted expense claims',
            'pay' => 'Mark approved expense claims as paid',
            'export' => 'Export employee expense claims',
        ]);

        $registry->module('finance_payables', [
            'view' => 'View vendors, vendor bills, and bill payments',
            'create' => 'Create vendors and draft vendor bills',
            'update' => 'Edit vendors and draft vendor bills',
            'post' => 'Post vendor bills to Accounts Payable',
            'pay' => 'Record vendor bill payments and WHT deductions',
            'void' => 'Void unpaid vendor bills and reverse ledger entries',
        ]);

        $registry->module('finance_tenders', [
            'view' => 'View won tenders and tender revenue tracking',
            'create' => 'Register won tenders and linked tender invoices',
        ]);

        Gate::policy(FinanceAccount::class, FinanceAccountPolicy::class);
        Gate::policy(FinanceTaxRate::class, FinanceTaxRatePolicy::class);
        Gate::policy(FinanceTaxType::class, FinanceTaxTypePolicy::class);
        Gate::policy(FinanceFiscalPeriod::class, FinanceFiscalPeriodPolicy::class);
        Gate::policy(FinanceCostCenter::class, FinanceCostCenterPolicy::class);
        Gate::policy(FinanceExpenseCategory::class, FinanceExpenseCategoryPolicy::class);
        Gate::policy(FinanceInvoice::class, FinanceInvoicePolicy::class);
        Gate::policy(FinanceExpense::class, FinanceExpensePolicy::class);
        Gate::policy(FinanceJournalEntry::class, FinanceJournalEntryPolicy::class);
        Gate::policy(FinanceVendor::class, FinanceVendorPolicy::class);
        Gate::policy(FinanceBill::class, FinanceBillPolicy::class);
        Gate::policy(FinanceBankAccount::class, FinanceBankAccountPolicy::class);
    }
}
