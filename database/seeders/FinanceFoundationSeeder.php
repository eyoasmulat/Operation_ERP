<?php

namespace Database\Seeders;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
use App\Support\EthiopianCalendar;
use Illuminate\Database\Seeder;

class FinanceFoundationSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['code' => '1000', 'name' => 'Cash & Bank', 'type' => AccountType::Asset, 'is_system' => true, 'is_cash_account' => true],
            ['code' => '1100', 'name' => 'Accounts Receivable', 'type' => AccountType::Asset, 'is_system' => true, 'is_cash_account' => false],
            ['code' => '1150', 'name' => 'Withholding Tax Receivable', 'type' => AccountType::Asset, 'is_system' => true, 'is_cash_account' => false],
            ['code' => '1160', 'name' => 'Input VAT Receivable', 'type' => AccountType::Asset, 'is_system' => true, 'is_cash_account' => false],
            ['code' => '1170', 'name' => 'Advance Corporate Income Tax Receivable', 'type' => AccountType::Asset, 'is_system' => true, 'is_cash_account' => false],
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
                    'is_cash_account' => $row['is_cash_account'] ?? false,
                    'is_active' => true,
                ],
            );
        }

        $taxTypes = [
            ['code' => 'VAT', 'name' => 'Value Added Tax (VAT)'],
            ['code' => 'WITHHOLDING', 'name' => 'Withholding Tax'],
            ['code' => 'SALES', 'name' => 'Sales Tax'],
            ['code' => 'EXCISE', 'name' => 'Excise Tax'],
            ['code' => 'OTHER', 'name' => 'Other Tax'],
        ];

        $seededTaxTypes = [];
        foreach ($taxTypes as $tt) {
            $seededTaxTypes[$tt['code']] = FinanceTaxType::query()->firstOrCreate(
                ['code' => $tt['code']],
                ['name' => $tt['name'], 'is_active' => true],
            );
        }

        FinanceTaxRate::query()->firstOrCreate(
            ['code' => 'VAT15'],
            [
                'name' => 'Standard VAT (15%)',
                'rate' => 15.0000,
                'tax_type_id' => $seededTaxTypes['VAT']->id,
                'type' => $seededTaxTypes['VAT']->name,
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
                'tax_type_id' => $seededTaxTypes['WITHHOLDING']->id,
                'type' => $seededTaxTypes['WITHHOLDING']->name,
                'is_inclusive' => false,
                'tax_account_id' => $seededAccounts['2150']->id,
                'is_default' => false,
                'is_active' => true,
            ],
        );

        FinanceTaxRate::query()->firstOrCreate(
            ['code' => 'WHT3'],
            [
                'name' => 'Withholding Tax (3%)',
                'rate' => 3.0000,
                'tax_type_id' => $seededTaxTypes['WITHHOLDING']->id,
                'type' => $seededTaxTypes['WITHHOLDING']->name,
                'is_inclusive' => false,
                'tax_account_id' => $seededAccounts['2150']->id,
                'is_default' => false,
                'is_active' => true,
            ],
        );

        // Seed current & previous Ethiopian Fiscal Years (Hamle 1 – Sene 30, 12 ERCA-aligned monthly periods)
        $ecNow = EthiopianCalendar::toEthiopian(now());
        $currentEfy = $ecNow['month'] >= 11 ? $ecNow['year'] + 1 : $ecNow['year'];

        foreach ([$currentEfy - 1, $currentEfy] as $efy) {
            $range = EthiopianCalendar::fiscalYearRange($efy);
            $fy = FinanceFiscalYear::query()->firstOrCreate(
                ['name' => $range['name']],
                [
                    'starts_on' => $range['starts_on'],
                    'ends_on' => $range['ends_on'],
                    'status' => FiscalPeriodStatus::Open->value,
                ],
            );

            $slices = EthiopianCalendar::buildMonthlySlices($range['starts_on'], $range['ends_on']);
            foreach ($slices as $slice) {
                FinanceFiscalPeriod::query()->firstOrCreate(
                    ['fiscal_year_id' => $fy->id, 'name' => $slice['name']],
                    [
                        'starts_on' => $slice['starts_on'],
                        'ends_on' => $slice['ends_on'],
                        'fiscal_year' => $efy,
                        'status' => FiscalPeriodStatus::Open->value,
                    ],
                );
            }
        }

        $categories = [
            ['code' => 'TRAVEL', 'name' => 'Travel & Transport'],
            ['code' => 'MEALS', 'name' => 'Meals & Entertainment'],
            ['code' => 'SUPPLIES', 'name' => 'Office Supplies'],
            ['code' => 'SOFTWARE', 'name' => 'Software & Subscriptions'],
            ['code' => 'UTILITIES', 'name' => 'Utilities & Telecom'],
            ['code' => 'EQUIPMENT', 'name' => 'Equipment & Hardware'],
            ['code' => 'TRAINING', 'name' => 'Training & Events'],
            ['code' => 'OTHER', 'name' => 'Other Operating Expense'],
        ];

        foreach ($categories as $cat) {
            FinanceExpenseCategory::query()->firstOrCreate(
                ['code' => $cat['code']],
                [
                    'name' => $cat['name'],
                    'default_account_id' => $seededAccounts['5000']->id,
                    'is_active' => true,
                ],
            );
        }
    }
}
