<?php

namespace App\Services\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
use App\Support\EthiopianCalendar;

/**
 * Idempotently provisions the finance foundation from config/finance.php:
 * system accounts, tax types/rates, Ethiopian fiscal years/periods, and
 * expense categories. Used by FinanceFoundationSeeder (CI, fresh installs)
 * and by the in-app finance setup wizard — one implementation, no drift.
 */
final class FinanceFoundationProvisioner
{
    /** @return array{accounts: int, tax_types: int, tax_rates: int, fiscal_years: int, expense_categories: int} */
    public function provision(): array
    {
        $seededAccounts = $this->provisionAccounts();
        $seededTaxTypes = $this->provisionTaxTypes();
        $this->provisionTaxRates($seededAccounts, $seededTaxTypes);
        $fiscalYears = $this->provisionFiscalYears();
        $this->provisionExpenseCategories($seededAccounts);

        return [
            'accounts' => count($seededAccounts),
            'tax_types' => count($seededTaxTypes),
            'tax_rates' => count(config('finance.tax_rates', [])),
            'fiscal_years' => $fiscalYears,
            'expense_categories' => count(config('finance.expense_categories', [])),
        ];
    }

    /**
     * @return array<string, FinanceAccount> code => account
     */
    private function provisionAccounts(): array
    {
        $currency = (string) config('finance.currency', 'ETB');
        $seeded = [];

        foreach (config('finance.system_accounts', []) as $role => $definition) {
            /** @var AccountType $type */
            $type = $definition['type'];

            $seeded[$definition['code']] = FinanceAccount::query()->firstOrCreate(
                ['code' => $definition['code']],
                [
                    'name' => $definition['name'],
                    'type' => $type->value,
                    'normal_balance' => $type->normalBalance(),
                    'currency' => $currency,
                    'is_system' => true,
                    'is_cash_account' => (bool) ($definition['is_cash_account'] ?? false),
                    'is_active' => true,
                ],
            );
        }

        return $seeded;
    }

    /**
     * @return array<string, FinanceTaxType> code => tax type
     */
    private function provisionTaxTypes(): array
    {
        $seeded = [];

        foreach (config('finance.tax_types', []) as $row) {
            $seeded[$row['code']] = FinanceTaxType::query()->firstOrCreate(
                ['code' => $row['code']],
                ['name' => $row['name'], 'is_active' => true],
            );
        }

        return $seeded;
    }

    /**
     * @param  array<string, FinanceAccount>  $accounts
     * @param  array<string, FinanceTaxType>  $taxTypes
     */
    private function provisionTaxRates(array $accounts, array $taxTypes): void
    {
        foreach (config('finance.tax_rates', []) as $row) {
            $taxType = $taxTypes[$row['tax_type']] ?? null;
            $account = $accounts[$this->codeForRole((string) $row['account_role'])] ?? null;

            if ($taxType === null || $account === null) {
                continue;
            }

            FinanceTaxRate::query()->firstOrCreate(
                ['code' => $row['code']],
                [
                    'name' => $row['name'],
                    'rate' => (float) $row['rate'],
                    'tax_type_id' => $taxType->id,
                    'type' => $taxType->name,
                    'is_inclusive' => false,
                    'tax_account_id' => $account->id,
                    'is_default' => (bool) $row['is_default'],
                    'is_active' => true,
                ],
            );
        }
    }

    /**
     * Seed current & previous Ethiopian Fiscal Years (Hamle 1 – Sene 30,
     * 12 ERCA-aligned monthly periods).
     */
    private function provisionFiscalYears(): int
    {
        $ecNow = EthiopianCalendar::toEthiopian(now());
        $currentEfy = $ecNow['month'] >= 11 ? $ecNow['year'] + 1 : $ecNow['year'];

        $years = 0;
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
            $years++;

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

        return $years;
    }

    /**
     * @param  array<string, FinanceAccount>  $accounts
     */
    private function provisionExpenseCategories(array $accounts): void
    {
        $defaultAccount = $accounts[$this->codeForRole('operating_expenses')] ?? null;

        if ($defaultAccount === null) {
            return;
        }

        foreach (config('finance.expense_categories', []) as $row) {
            FinanceExpenseCategory::query()->firstOrCreate(
                ['code' => $row['code']],
                [
                    'name' => $row['name'],
                    'default_account_id' => $defaultAccount->id,
                    'is_active' => true,
                ],
            );
        }
    }

    private function codeForRole(string $role): string
    {
        return (string) config("finance.system_accounts.{$role}.code", '');
    }
}
