<?php

namespace App\Services\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceConfigurationService
{
    public function __construct(
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAccount(array $data, User $actor): FinanceAccount
    {
        $type = AccountType::from((string) $data['type']);
        $parentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($parentId !== null) {
            $parent = FinanceAccount::query()->findOrFail($parentId);

            if ($parent->type !== $type) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Parent account must have the same account type.',
                ]);
            }
        }

        return FinanceAccount::query()->create([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'type' => $type->value,
            'parent_id' => $parentId,
            'normal_balance' => $type->normalBalance(),
            'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
            'is_system' => false,
            'is_active' => true,
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
            'created_by' => $actor->getKey(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAccount(FinanceAccount $account, array $data, User $actor): FinanceAccount
    {
        $type = AccountType::from((string) $data['type']);

        if ($account->is_system && $account->type !== $type) {
            throw ValidationException::withMessages([
                'type' => 'System account types cannot be changed.',
            ]);
        }

        $parentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($parentId !== null) {
            $this->assertValidParentAccount($account, $parentId, $type);
        }

        $account->update([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'type' => $type->value,
            'parent_id' => $parentId,
            'normal_balance' => $type->normalBalance(),
            'currency' => strtoupper(trim((string) ($data['currency'] ?? $account->currency ?? 'ETB'))),
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
        ]);

        return $account->fresh();
    }

    public function setAccountActive(FinanceAccount $account, bool $active): FinanceAccount
    {
        if (! $active && $account->is_system) {
            throw ValidationException::withMessages([
                'account' => 'System accounts cannot be deactivated.',
            ]);
        }

        if (! $active && FinanceTaxRate::query()->where('tax_account_id', $account->id)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'account' => 'This account is linked to an active tax rate. Reassign or deactivate the tax rate first.',
            ]);
        }

        $account->update(['is_active' => $active]);

        return $account->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTaxRate(array $data, User $actor): FinanceTaxRate
    {
        return DB::transaction(function () use ($data, $actor): FinanceTaxRate {
            $taxType = FinanceTaxType::query()->findOrFail((int) $data['tax_type_id']);
            $isDefault = (bool) ($data['is_default'] ?? false);

            if ($isDefault) {
                FinanceTaxRate::query()
                    ->where('tax_type_id', $taxType->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return FinanceTaxRate::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'rate' => $data['rate'],
                'tax_type_id' => $taxType->id,
                'type' => $taxType->name,
                'is_inclusive' => (bool) ($data['is_inclusive'] ?? false),
                'tax_account_id' => ! empty($data['tax_account_id']) ? (int) $data['tax_account_id'] : null,
                'is_default' => $isDefault,
                'is_active' => true,
                'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
                'created_by' => $actor->getKey(),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTaxRate(FinanceTaxRate $taxRate, array $data): FinanceTaxRate
    {
        return DB::transaction(function () use ($taxRate, $data): FinanceTaxRate {
            $taxType = FinanceTaxType::query()->findOrFail((int) $data['tax_type_id']);
            $isDefault = (bool) ($data['is_default'] ?? false);

            if ($isDefault) {
                FinanceTaxRate::query()
                    ->where('tax_type_id', $taxType->id)
                    ->where('id', '!=', $taxRate->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $taxRate->update([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'rate' => $data['rate'],
                'tax_type_id' => $taxType->id,
                'type' => $taxType->name,
                'is_inclusive' => (bool) ($data['is_inclusive'] ?? false),
                'tax_account_id' => ! empty($data['tax_account_id']) ? (int) $data['tax_account_id'] : null,
                'is_default' => $isDefault,
                'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
            ]);

            return $taxRate->fresh();
        });
    }

    public function setTaxRateActive(FinanceTaxRate $taxRate, bool $active): FinanceTaxRate
    {
        $taxRate->update([
            'is_active' => $active,
            'is_default' => $active ? $taxRate->is_default : false,
        ]);

        return $taxRate->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createFiscalPeriod(array $data, User $actor): FinanceFiscalPeriod
    {
        $this->assertNoOverlappingFiscalPeriod((string) $data['starts_on'], (string) $data['ends_on']);

        return FinanceFiscalPeriod::query()->create([
            'name' => trim((string) $data['name']),
            'fiscal_year' => (int) $data['fiscal_year'],
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'status' => FiscalPeriodStatus::Open->value,
            'created_by' => $actor->getKey(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateFiscalPeriod(FinanceFiscalPeriod $period, array $data): FinanceFiscalPeriod
    {
        if ($period->isClosed()) {
            throw ValidationException::withMessages([
                'period' => 'Closed fiscal periods cannot be edited. Reopen the period first.',
            ]);
        }

        $this->assertNoOverlappingFiscalPeriod((string) $data['starts_on'], (string) $data['ends_on'], (int) $period->id);

        $period->update([
            'name' => trim((string) $data['name']),
            'fiscal_year' => (int) $data['fiscal_year'],
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
        ]);

        return $period->fresh();
    }

    public function closeFiscalPeriod(FinanceFiscalPeriod $period, User $actor): FinanceFiscalPeriod
    {
        if ($period->isClosed()) {
            return $period;
        }

        return DB::transaction(function () use ($period, $actor): FinanceFiscalPeriod {
            $period->update([
                'status' => FiscalPeriodStatus::Closed->value,
                'closed_at' => now(),
                'closed_by' => $actor->getKey(),
            ]);

            $this->audit->record('finance_fiscal_period.closed', $period, ['status' => 'open'], ['status' => 'closed'], null, $actor);

            return $period->fresh();
        });
    }

    public function reopenFiscalPeriod(FinanceFiscalPeriod $period, User $actor): FinanceFiscalPeriod
    {
        if (! $period->isClosed()) {
            return $period;
        }

        return DB::transaction(function () use ($period, $actor): FinanceFiscalPeriod {
            $period->update([
                'status' => FiscalPeriodStatus::Open->value,
                'closed_at' => null,
                'closed_by' => null,
            ]);

            $this->audit->record('finance_fiscal_period.reopened', $period, ['status' => 'closed'], ['status' => 'open'], null, $actor);

            return $period->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCostCenter(array $data, User $actor): FinanceCostCenter
    {
        return FinanceCostCenter::query()->create([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'organizational_unit_id' => ! empty($data['organizational_unit_id']) ? (int) $data['organizational_unit_id'] : null,
            'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
            'manager_user_id' => ! empty($data['manager_user_id']) ? (int) $data['manager_user_id'] : null,
            'annual_budget' => isset($data['annual_budget']) && $data['annual_budget'] !== '' ? $data['annual_budget'] : null,
            'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
            'is_active' => true,
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
            'created_by' => $actor->getKey(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateCostCenter(FinanceCostCenter $costCenter, array $data): FinanceCostCenter
    {
        $costCenter->update([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'organizational_unit_id' => ! empty($data['organizational_unit_id']) ? (int) $data['organizational_unit_id'] : null,
            'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
            'manager_user_id' => ! empty($data['manager_user_id']) ? (int) $data['manager_user_id'] : null,
            'annual_budget' => isset($data['annual_budget']) && $data['annual_budget'] !== '' ? $data['annual_budget'] : null,
            'currency' => strtoupper(trim((string) ($data['currency'] ?? $costCenter->currency ?? 'ETB'))),
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
        ]);

        return $costCenter->fresh();
    }

    public function setCostCenterActive(FinanceCostCenter $costCenter, bool $active): FinanceCostCenter
    {
        $costCenter->update(['is_active' => $active]);

        return $costCenter->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createExpenseCategory(array $data, User $actor): FinanceExpenseCategory
    {
        return FinanceExpenseCategory::query()->create([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'default_account_id' => ! empty($data['default_account_id']) ? (int) $data['default_account_id'] : null,
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
            'is_active' => true,
            'created_by' => $actor->getKey(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateExpenseCategory(FinanceExpenseCategory $category, array $data): FinanceExpenseCategory
    {
        $category->update([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'default_account_id' => ! empty($data['default_account_id']) ? (int) $data['default_account_id'] : null,
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
        ]);

        return $category->fresh();
    }

    public function setExpenseCategoryActive(FinanceExpenseCategory $category, bool $active): FinanceExpenseCategory
    {
        $category->update(['is_active' => $active]);

        return $category->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTaxType(array $data, User $actor): FinanceTaxType
    {
        return FinanceTaxType::query()->create([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
            'is_active' => true,
            'created_by' => $actor->getKey(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTaxType(FinanceTaxType $taxType, array $data): FinanceTaxType
    {
        $taxType->update([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
        ]);

        return $taxType->fresh();
    }

    public function setTaxTypeActive(FinanceTaxType $taxType, bool $active): FinanceTaxType
    {
        $taxType->update(['is_active' => $active]);

        return $taxType->fresh();
    }

    private function assertValidParentAccount(FinanceAccount $account, int $parentId, AccountType $type): void
    {
        if ($parentId === (int) $account->id) {
            throw ValidationException::withMessages([
                'parent_id' => 'An account cannot be its own parent.',
            ]);
        }

        $parent = FinanceAccount::query()->findOrFail($parentId);

        if ($parent->type !== $type) {
            throw ValidationException::withMessages([
                'parent_id' => 'Parent account must have the same account type.',
            ]);
        }

        $cursor = $parent;
        $visited = [(int) $account->id];

        while ($cursor !== null) {
            if (in_array((int) $cursor->id, $visited, true)) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Cannot create a circular parent account hierarchy.',
                ]);
            }

            $visited[] = (int) $cursor->id;
            $cursor = $cursor->parent_id ? FinanceAccount::query()->find($cursor->parent_id) : null;
        }
    }

    private function assertNoOverlappingFiscalPeriod(string $startsOn, string $endsOn, ?int $ignoreId = null): void
    {
        $overlap = FinanceFiscalPeriod::query()
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('starts_on', '<=', $endsOn)
            ->where('ends_on', '>=', $startsOn)
            ->first();

        if ($overlap !== null) {
            throw ValidationException::withMessages([
                'starts_on' => "Date range overlaps with existing fiscal period \"{$overlap->name}\".",
            ]);
        }
    }
}
