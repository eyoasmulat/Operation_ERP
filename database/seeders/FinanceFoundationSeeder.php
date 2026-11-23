<?php

namespace Database\Seeders;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Enums\Finance\TaxType;
use App\Models\FinanceAccount;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceTaxRate;
use Illuminate\Database\Seeder;

class FinanceFoundationSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['code' => '1000', 'name' => 'Cash & Bank', 'type' => AccountType::Asset, 'is_system' => true],
            ['code' => '1100', 'name' => 'Accounts Receivable', 'type' => AccountType::Asset, 'is_system' => true],
            ['code' => '2000', 'name' => 'Accounts Payable', 'type' => AccountType::Liability, 'is_system' => true],
            ['code' => '2100', 'name' => 'VAT Payable', 'type' => AccountType::Liability, 'is_system' => true],
            ['code' => '2150', 'name' => 'Withholding Tax Payable', 'type' => AccountType::Liability, 'is_system' => true],
            ['code' => '2200', 'name' => 'Employee Expenses Payable', 'type' => AccountType::Liability, 'is_system' => true],
            ['code' => '3000', 'name' => "Owner's Equity", 'type' => AccountType::Equity, 'is_system' => true],
            ['code' => '4000', 'name' => 'Service Revenue', 'type' => AccountType::Revenue, 'is_system' => true],
            ['code' => '5000', 'name' => 'Operating Expenses', 'type' => AccountType::Expense, 'is_system' => true],
        ];

        $seededAccounts = [];

        foreach ($accounts as $row) {
            /** @var AccountType $type */
            $type = $row['type'];

            $seededAccounts[$row['code']] = FinanceAccount::query()->firstOrCreate(
                ['code' => $row['code']],
                [
                    'name' => $row['name'],
                    'type' => $type->value,
                    'normal_balance' => $type->normalBalance(),
                    'currency' => 'ETB',
                    'is_system' => $row['is_system'],
                    'is_active' => true,
                ],
            );
        }

        FinanceTaxRate::query()->firstOrCreate(
            ['code' => 'VAT15'],
            [
                'name' => 'Standard VAT (15%)',
                'rate' => 15.0000,
                'type' => TaxType::Vat->value,
                'is_inclusive' => false,
                'tax_account_id' => $seededAccounts['2100']->id,
                'is_default' => true,
                'is_active' => true,
            ],
        );

        FinanceTaxRate::query()->firstOrCreate(
            ['code' => 'WHT2'],
            [
                'name' => 'Withholding Tax (2%)',
                'rate' => 2.0000,
                'type' => TaxType::Withholding->value,
                'is_inclusive' => false,
                'tax_account_id' => $seededAccounts['2150']->id,
                'is_default' => false,
                'is_active' => true,
            ],
        );

        $year = (int) now()->format('Y');

        FinanceFiscalPeriod::query()->firstOrCreate(
            ['name' => "FY {$year}", 'fiscal_year' => $year],
            [
                'starts_on' => "{$year}-01-01",
                'ends_on' => "{$year}-12-31",
                'status' => FiscalPeriodStatus::Open->value,
            ],
        );
    }
}
