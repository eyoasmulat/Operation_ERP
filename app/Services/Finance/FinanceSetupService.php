<?php

namespace App\Services\Finance;

use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
use App\Models\User;
use App\Services\Audit\AuditTrail;

/**
 * Answers "can finance be used yet?" for the setup guard and checklist.
 *
 * Blocking gaps (missing system accounts, no open fiscal period covering
 * today) redirect finance pages to the setup wizard. Advisory gaps (tax
 * types, default tax rate, expense categories) are warnings only — the
 * provisioner fills them, but nothing hard-fails without them.
 */
final class FinanceSetupService
{
    public function __construct(
        private readonly FinanceSystemAccounts $accounts,
        private readonly FinanceFoundationProvisioner $provisioner,
    ) {}

    /**
     * @return array{
     *     ready: bool,
     *     missing_account_roles: list<string>,
     *     missing_accounts: list<array{role: string, code: string, name: string}>,
     *     has_open_period_for_today: bool,
     *     open_period: ?array{name: string, starts_on: string, ends_on: string},
     *     warnings: list<array{key: string, message: string}>,
     * }
     */
    public function status(): array
    {
        $missingRoles = $this->accounts->missingRoles();
        $definitions = $this->accounts->definitions();

        $missingAccounts = [];
        foreach ($missingRoles as $role) {
            $definition = $definitions[$role];
            $missingAccounts[] = [
                'role' => $role,
                'code' => (string) $definition['code'],
                'name' => (string) $definition['name'],
            ];
        }

        $today = now()->toDateString();
        $openPeriod = FinanceFiscalPeriod::query()
            ->where('status', FiscalPeriodStatus::Open->value)
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->orderBy('starts_on')
            ->first(['name', 'starts_on', 'ends_on']);

        $warnings = [];
        if (FinanceTaxType::query()->where('is_active', true)->doesntExist()) {
            $warnings[] = [
                'key' => 'tax_types',
                'message' => 'No active tax types — invoices and bills cannot apply VAT or WHT.',
            ];
        }
        if (FinanceTaxRate::query()->where('is_active', true)->where('is_default', true)->doesntExist()) {
            $warnings[] = [
                'key' => 'default_tax_rate',
                'message' => 'No default tax rate — tax must be entered manually on each line.',
            ];
        }
        if (FinanceExpenseCategory::query()->where('is_active', true)->doesntExist()) {
            $warnings[] = [
                'key' => 'expense_categories',
                'message' => 'No active expense categories — expense claims have no category list.',
            ];
        }

        $ready = $missingRoles === [] && $openPeriod !== null;

        return [
            'ready' => $ready,
            'missing_account_roles' => $missingRoles,
            'missing_accounts' => $missingAccounts,
            'has_open_period_for_today' => $openPeriod !== null,
            'open_period' => $openPeriod === null ? null : [
                'name' => $openPeriod->name,
                'starts_on' => $openPeriod->starts_on->toDateString(),
                'ends_on' => $openPeriod->ends_on->toDateString(),
            ],
            'warnings' => $warnings,
        ];
    }

    public function isReady(): bool
    {
        return $this->status()['ready'];
    }

    /**
     * Run the setup wizard: provision everything idempotently from
     * config/finance.php (same code path as FinanceFoundationSeeder).
     *
     * @return array{accounts: int, tax_types: int, tax_rates: int, fiscal_years: int, expense_categories: int}
     */
    public function initialize(?User $actor): array
    {
        $result = $this->provisioner->provision();

        // Audit the wizard run against the first system account as subject.
        $subject = $this->accounts->accountOrNull('cash');
        if ($subject !== null) {
            app(AuditTrail::class)->record(
                'finance_setup.initialized',
                $subject,
                null,
                $result,
                'Finance setup wizard',
                $actor,
            );
        }

        return $result;
    }
}
