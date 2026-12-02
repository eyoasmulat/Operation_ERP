<?php

use App\Enums\Finance\AccountType;

/*
|--------------------------------------------------------------------------
| Finance foundation (single source of truth)
|--------------------------------------------------------------------------
|
| The system accounts below are resolved by role name throughout the finance
| services. Services never hard-code account codes; they ask
| App\Services\Finance\FinanceSystemAccounts for a role. The seeder and the
| in-app setup wizard both provision from this same list, so the three can
| never drift apart.
|
| Roles are grouped by purpose:
|  - "control" roles are single-instance ledger anchors (AR, AP, cash...).
|    They are resolved by the account code below and must exist exactly once.
|  - report roles (see tax_summary_roles) may additionally be satisfied by
|    user-created accounts tagged with finance_accounts.system_role, so a
|    business can add its own VAT/WHT accounts and still be counted.
|
*/

return [
    'system_accounts' => [
        'cash' => [
            'code' => '1000',
            'name' => 'Cash & Bank',
            'type' => AccountType::Asset,
            'is_cash_account' => true,
        ],
        'accounts_receivable' => [
            'code' => '1100',
            'name' => 'Accounts Receivable',
            'type' => AccountType::Asset,
        ],
        'wht_receivable' => [
            'code' => '1150',
            'name' => 'Withholding Tax Receivable',
            'type' => AccountType::Asset,
        ],
        'input_vat' => [
            'code' => '1160',
            'name' => 'Input VAT Receivable',
            'type' => AccountType::Asset,
        ],
        'advance_income_tax' => [
            'code' => '1170',
            'name' => 'Advance Corporate Income Tax Receivable',
            'type' => AccountType::Asset,
        ],
        'accounts_payable' => [
            'code' => '2000',
            'name' => 'Accounts Payable',
            'type' => AccountType::Liability,
        ],
        'vat_payable' => [
            'code' => '2100',
            'name' => 'VAT Payable',
            'type' => AccountType::Liability,
        ],
        'wht_payable' => [
            'code' => '2150',
            'name' => 'Withholding Tax Payable',
            'type' => AccountType::Liability,
        ],
        'employee_expenses_payable' => [
            'code' => '2200',
            'name' => 'Employee Expenses Payable',
            'type' => AccountType::Liability,
        ],
        'owners_equity' => [
            'code' => '3000',
            'name' => "Owner's Equity",
            'type' => AccountType::Equity,
        ],
        'revenue' => [
            'code' => '4000',
            'name' => 'Service Revenue',
            'type' => AccountType::Revenue,
        ],
        'operating_expenses' => [
            'code' => '5000',
            'name' => 'Operating Expenses',
            'type' => AccountType::Expense,
        ],
    ],

    /*
    | Roles whose balances are aggregated in tax summaries. Accounts carrying
    | one of these codes, OR tagged with the matching system_role, are counted.
    */
    'tax_summary_roles' => ['vat_payable', 'input_vat', 'wht_payable', 'wht_receivable', 'advance_income_tax'],

    'currency' => 'ETB',

    'tax_types' => [
        ['code' => 'VAT', 'name' => 'Value Added Tax (VAT)'],
        ['code' => 'WITHHOLDING', 'name' => 'Withholding Tax'],
        ['code' => 'SALES', 'name' => 'Sales Tax'],
        ['code' => 'EXCISE', 'name' => 'Excise Tax'],
        ['code' => 'OTHER', 'name' => 'Other Tax'],
    ],

    'tax_rates' => [
        ['code' => 'VAT15', 'name' => 'Standard VAT (15%)', 'rate' => 15.0, 'tax_type' => 'VAT', 'account_role' => 'vat_payable', 'is_default' => true],
        ['code' => 'WHT2', 'name' => 'Withholding Tax (2%)', 'rate' => 2.0, 'tax_type' => 'WITHHOLDING', 'account_role' => 'wht_payable', 'is_default' => false],
        ['code' => 'WHT3', 'name' => 'Withholding Tax (3%)', 'rate' => 3.0, 'tax_type' => 'WITHHOLDING', 'account_role' => 'wht_payable', 'is_default' => false],
    ],

    'expense_categories' => [
        ['code' => 'TRAVEL', 'name' => 'Travel & Transport'],
        ['code' => 'MEALS', 'name' => 'Meals & Entertainment'],
        ['code' => 'SUPPLIES', 'name' => 'Office Supplies'],
        ['code' => 'SOFTWARE', 'name' => 'Software & Subscriptions'],
        ['code' => 'UTILITIES', 'name' => 'Utilities & Telecom'],
        ['code' => 'EQUIPMENT', 'name' => 'Equipment & Hardware'],
        ['code' => 'TRAINING', 'name' => 'Training & Events'],
        ['code' => 'OTHER', 'name' => 'Other Operating Expense'],
    ],
];
