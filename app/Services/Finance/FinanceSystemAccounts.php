<?php

namespace App\Services\Finance;

use App\Enums\Finance\AccountType;
use App\Models\FinanceAccount;
use Illuminate\Validation\ValidationException;

/**
 * Resolves system accounts by semantic role (config/finance.php) so no service
 * ever hard-codes an account code. Also reports which roles are unprovisioned,
 * which powers the finance setup checklist and guard.
 */
final class FinanceSystemAccounts
{
    /**
     * Role => config row for every system account.
     *
     * @return array<string, array{code: string, name: string, type: AccountType, is_cash_account?: bool}>
     */
    public function definitions(): array
    {
        /** @var array<string, array{code: string, name: string, type: AccountType, is_cash_account?: bool}> */
        return config('finance.system_accounts', []);
    }

    /**
     * Roles aggregated by tax reports (config finance.tax_summary_roles).
     *
     * @return list<string>
     */
    public function taxSummaryRoles(): array
    {
        /** @var list<string> */
        return config('finance.tax_summary_roles', []);
    }

    /**
     * Fold per-account tax aggregates (from a query selecting code,
     * system_role, total_debit, total_credit) into one bucket per tax role so
     * a user-tagged account and the configured account never double-count and
     * are never silently dropped.
     *
     * @param  iterable<int, object>  $rows  rows exposing code, system_role, total_debit, total_credit
     * @return array<string, array{total_debit: float, total_credit: float}> keyed by tax role
     */
    public function foldTaxAggregates(iterable $rows): array
    {
        $folded = [];

        foreach ($rows as $row) {
            $role = $this->taxRoleFor((string) $row->code, $row->system_role ?? null);

            if ($role === null) {
                continue;
            }

            $folded[$role] = [
                'total_debit' => round(($folded[$role]['total_debit'] ?? 0.0) + (float) $row->total_debit, 2),
                'total_credit' => round(($folded[$role]['total_credit'] ?? 0.0) + (float) $row->total_credit, 2),
            ];
        }

        return $folded;
    }

    /**
     * Codes of the configured tax-summary accounts. Kept for callers that need
     * a plain code list (e.g. exports); aggregation should use taxRoleFor().
     *
     * @return list<string>
     */
    public function taxSummaryCodes(): array
    {
        $roles = $this->taxSummaryRoles();
        $definitions = $this->definitions();

        $codes = [];
        foreach ($roles as $role) {
            if (isset($definitions[$role]['code'])) {
                $codes[] = $definitions[$role]['code'];
            }
        }

        return $codes;
    }

    /**
     * Map one account row onto a tax-summary role, or null when the account
     * does not participate. A configured code wins; otherwise a user-tagged
     * system_role counts, which is how custom VAT/WHT accounts join reports.
     */
    public function taxRoleFor(string $code, ?string $systemRole): ?string
    {
        foreach ($this->definitions() as $role => $definition) {
            if ($definition['code'] === $code) {
                return in_array($role, $this->taxSummaryRoles(), true) ? $role : null;
            }
        }

        if ($systemRole !== null && in_array($systemRole, $this->taxSummaryRoles(), true)) {
            return $systemRole;
        }

        return null;
    }

    /**
     * Resolve a system account by role, failing with an actionable message
     * when setup has not been completed.
     *
     * @param  string  $role  one of the keys in config('finance.system_accounts')
     *
     * @throws ValidationException
     */
    public function account(string $role): FinanceAccount
    {
        $definition = $this->definitions()[$role] ?? null;

        if ($definition === null) {
            throw ValidationException::withMessages([
                'account' => "Unknown finance account role [{$role}]. Check config/finance.php.",
            ]);
        }

        $account = FinanceAccount::query()
            ->where('code', $definition['code'])
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'account' => "Required system account {$definition['name']} ({$definition['code']}) is missing. "
                    .'Complete finance setup at '.route('finance.setup.index').'.',
            ]);
        }

        return $account;
    }

    /** @throws ValidationException */
    public function cash(): FinanceAccount
    {
        return $this->account('cash');
    }

    /** @throws ValidationException */
    public function ar(): FinanceAccount
    {
        return $this->account('accounts_receivable');
    }

    /** @throws ValidationException */
    public function ap(): FinanceAccount
    {
        return $this->account('accounts_payable');
    }

    /** @throws ValidationException */
    public function vatPayable(): FinanceAccount
    {
        return $this->account('vat_payable');
    }

    /** @throws ValidationException */
    public function inputVat(): FinanceAccount
    {
        return $this->account('input_vat');
    }

    /** @throws ValidationException */
    public function whtPayable(): FinanceAccount
    {
        return $this->account('wht_payable');
    }

    /** @throws ValidationException */
    public function whtReceivable(): FinanceAccount
    {
        return $this->account('wht_receivable');
    }

    /** @throws ValidationException */
    public function employeeExpensesPayable(): FinanceAccount
    {
        return $this->account('employee_expenses_payable');
    }

    /** @throws ValidationException */
    public function revenue(): FinanceAccount
    {
        return $this->account('revenue');
    }

    /** @throws ValidationException */
    public function operatingExpenses(): FinanceAccount
    {
        return $this->account('operating_expenses');
    }

    /**
     * Lenient variant that returns null instead of throwing when the
     * configured account row does not exist yet.
     */
    public function accountOrNull(string $role): ?FinanceAccount
    {
        $definition = $this->definitions()[$role] ?? null;

        if ($definition === null) {
            return null;
        }

        return FinanceAccount::query()
            ->where('code', $definition['code'])
            ->first();
    }

    /**
     * Lenient variant for callers that fall back to "any active revenue
     * account" when the configured default is absent.
     */
    public function revenueOrNull(): ?FinanceAccount
    {
        $configured = $this->accountOrNull('revenue');

        if ($configured !== null) {
            return $configured;
        }

        return FinanceAccount::query()
            ->where('type', 'revenue')
            ->where('is_active', true)
            ->orderBy('code')
            ->first();
    }

    /**
     * Roles whose configured account row is absent from the chart of accounts.
     *
     * @return list<string>
     */
    public function missingRoles(): array
    {
        $codes = array_values(array_map(
            static fn (array $definition): string => $definition['code'],
            $this->definitions(),
        ));

        $present = FinanceAccount::query()
            ->whereIn('code', $codes)
            ->pluck('code')
            ->all();

        $missing = [];
        foreach ($this->definitions() as $role => $definition) {
            if (! in_array($definition['code'], $present, true)) {
                $missing[] = $role;
            }
        }

        return $missing;
    }
}
