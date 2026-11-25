<?php

namespace App\Services\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceCostCenterBudget;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Support\EthiopianCalendar;
use Illuminate\Support\Carbon;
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
     * Create a Fiscal Year and automatically generate its child periods (monthly, quarterly, or yearly).
     *
     * @param  array{name: string, starts_on: string, ends_on: string, period_structure?: string}  $data
     */
    public function createFiscalYear(array $data, User $actor): FinanceFiscalYear
    {
        $startsOn = (string) $data['starts_on'];
        $endsOn = (string) $data['ends_on'];
        $structure = (string) ($data['period_structure'] ?? 'monthly');

        $overlapYear = FinanceFiscalYear::query()
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->exists();

        if ($overlapYear) {
            throw ValidationException::withMessages([
                'starts_on' => 'This date range overlaps an existing fiscal year.',
            ]);
        }

        $this->assertNoOverlappingFiscalPeriod($startsOn, $endsOn);

        return DB::transaction(function () use ($data, $startsOn, $endsOn, $structure, $actor): FinanceFiscalYear {
            $year = FinanceFiscalYear::query()->create([
                'name' => trim((string) $data['name']),
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'status' => FiscalPeriodStatus::Open->value,
                'created_by' => $actor->getKey(),
            ]);

            $start = Carbon::parse($startsOn)->startOfDay();
            $end = Carbon::parse($endsOn)->startOfDay();
            $yearNumber = $start->year;

            $slices = $this->buildPeriodSlices($year->name, $start, $end, $structure);

            foreach ($slices as $slice) {
                FinanceFiscalPeriod::query()->create([
                    'fiscal_year_id' => $year->id,
                    'name' => $slice['name'],
                    'fiscal_year' => $yearNumber,
                    'starts_on' => $slice['starts_on'],
                    'ends_on' => $slice['ends_on'],
                    'status' => FiscalPeriodStatus::Open->value,
                    'created_by' => $actor->getKey(),
                ]);
            }

            $this->audit->record(
                'finance_fiscal_year.created',
                $year,
                null,
                ['structure' => $structure, 'periods_generated' => count($slices)],
                null,
                $actor,
            );

            return $year->fresh(['periods']);
        });
    }

    public function closeFiscalYear(FinanceFiscalYear $year, User $actor): FinanceFiscalYear
    {
        if ($year->isClosed()) {
            return $year;
        }

        if ($year->ends_on->gt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                'period' => "Cannot close \"{$year->name}\" before its end date ({$year->ends_on->toDateString()}).",
            ]);
        }

        $hasEarlierOpenYear = FinanceFiscalYear::query()
            ->where('status', FiscalPeriodStatus::Open->value)
            ->whereDate('ends_on', '<', $year->starts_on)
            ->exists();

        if ($hasEarlierOpenYear) {
            throw ValidationException::withMessages([
                'period' => 'Close earlier open fiscal years before closing this fiscal year.',
            ]);
        }

        $openChildCount = $year->periods()
            ->where('status', FiscalPeriodStatus::Open->value)
            ->count();

        if ($openChildCount > 0) {
            throw ValidationException::withMessages([
                'period' => "Close all {$openChildCount} open period(s) in \"{$year->name}\" before closing the fiscal year.",
            ]);
        }

        return DB::transaction(function () use ($year, $actor): FinanceFiscalYear {
            $year->update([
                'status' => FiscalPeriodStatus::Closed->value,
                'closed_at' => now(),
                'closed_by' => $actor->getKey(),
            ]);

            $this->audit->record('finance_fiscal_year.closed', $year, ['status' => 'open'], ['status' => 'closed'], null, $actor);

            return $year->fresh();
        });
    }

    public function reopenFiscalYear(FinanceFiscalYear $year, User $actor): FinanceFiscalYear
    {
        if (! $year->isClosed()) {
            return $year;
        }

        return DB::transaction(function () use ($year, $actor): FinanceFiscalYear {
            $year->update([
                'status' => FiscalPeriodStatus::Open->value,
                'closed_at' => null,
                'closed_by' => null,
            ]);

            $this->audit->record('finance_fiscal_year.reopened', $year, ['status' => 'closed'], ['status' => 'open'], null, $actor);

            return $year->fresh();
        });
    }

    /**
     * Save or clear annual cost center budgets for an open fiscal year.
     *
     * @param  list<array{cost_center_id: int, budget_amount: float|int|string|null}>  $entries
     */
    public function syncYearBudgets(FinanceFiscalYear $year, array $entries, User $actor): void
    {
        if ($year->isClosed()) {
            throw ValidationException::withMessages([
                'period' => 'Cannot modify budgets for a closed fiscal year.',
            ]);
        }

        DB::transaction(function () use ($year, $entries, $actor): void {
            $costCenters = FinanceCostCenter::query()
                ->whereIn('id', array_column($entries, 'cost_center_id'))
                ->get(['id', 'currency'])
                ->keyBy('id');

            $saved = 0;

            foreach ($entries as $entry) {
                $ccId = (int) $entry['cost_center_id'];
                /** @var FinanceCostCenter|null $cc */
                $cc = $costCenters->get($ccId);
                if ($cc === null) {
                    continue;
                }

                $raw = $entry['budget_amount'] ?? null;
                if ($raw === null || $raw === '') {
                    FinanceCostCenterBudget::query()
                        ->where('fiscal_year_id', $year->id)
                        ->where('cost_center_id', $ccId)
                        ->delete();

                    continue;
                }

                FinanceCostCenterBudget::query()->updateOrCreate(
                    [
                        'fiscal_year_id' => $year->id,
                        'cost_center_id' => $ccId,
                    ],
                    [
                        'budget_amount' => round((float) $raw, 2),
                        'currency' => $cc->currency ?: 'ETB',
                        'created_by' => $actor->getKey(),
                    ],
                );
                $saved++;
            }

            $this->audit->record('finance_fiscal_year.budgets_updated', $year, null, ['budget_count' => $saved], null, $actor);
        });
    }

    public function copyBudgetsFromPreviousYear(FinanceFiscalYear $targetYear, User $actor): int
    {
        if ($targetYear->isClosed()) {
            throw ValidationException::withMessages([
                'period' => 'Cannot modify budgets for a closed fiscal year.',
            ]);
        }

        $previousYear = $this->findPreviousYearWithBudgets($targetYear);
        if ($previousYear === null) {
            throw ValidationException::withMessages([
                'period' => 'No prior fiscal year with budgets was found to copy from.',
            ]);
        }

        return DB::transaction(function () use ($targetYear, $previousYear, $actor): int {
            $sourceBudgets = FinanceCostCenterBudget::query()
                ->where('fiscal_year_id', $previousYear->id)
                ->get();

            foreach ($sourceBudgets as $source) {
                FinanceCostCenterBudget::query()->updateOrCreate(
                    [
                        'fiscal_year_id' => $targetYear->id,
                        'cost_center_id' => $source->cost_center_id,
                    ],
                    [
                        'budget_amount' => $source->budget_amount,
                        'currency' => $source->currency ?: 'ETB',
                        'notes' => "Copied from {$previousYear->name}",
                        'created_by' => $actor->getKey(),
                    ],
                );
            }

            $this->audit->record(
                'finance_fiscal_year.budgets_copied',
                $targetYear,
                null,
                ['from_year_id' => $previousYear->id, 'count' => $sourceBudgets->count()],
                null,
                $actor,
            );

            return $sourceBudgets->count();
        });
    }

    public function findPreviousYearWithBudgets(FinanceFiscalYear $year): ?FinanceFiscalYear
    {
        return FinanceFiscalYear::query()
            ->whereDate('ends_on', '<', $year->starts_on)
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('finance_cost_center_budgets')
                    ->whereColumn('finance_cost_center_budgets.fiscal_year_id', 'finance_fiscal_years.id');
            })
            ->orderByDesc('ends_on')
            ->first();
    }

    /**
     * @return list<array{name: string, starts_on: string, ends_on: string}>
     */
    private function buildPeriodSlices(string $yearName, Carbon $start, Carbon $end, string $structure): array
    {
        if ($structure === 'ethiopian_monthly') {
            return EthiopianCalendar::buildMonthlySlices($start, $end);
        }

        if ($structure === 'yearly') {
            return [[
                'name' => $yearName,
                'starts_on' => $start->toDateString(),
                'ends_on' => $end->toDateString(),
            ]];
        }

        $monthsPerSlice = $structure === 'quarterly' ? 3 : 1;
        $slices = [];
        $cursor = $start->copy();
        $index = 1;

        while ($cursor->lte($end)) {
            $nextStart = $cursor->copy()->addMonthsNoOverflow($monthsPerSlice);
            $sliceEnd = $nextStart->copy()->subDay();

            if ($sliceEnd->gt($end)) {
                $sliceEnd = $end->copy();
            }

            $name = $structure === 'quarterly'
                ? "{$yearName} Q{$index}"
                : $cursor->format('M Y');

            $slices[] = [
                'name' => $name,
                'starts_on' => $cursor->toDateString(),
                'ends_on' => $sliceEnd->toDateString(),
            ];

            $cursor = $sliceEnd->copy()->addDay();
            $index++;

            if ($index > 24) {
                break;
            }
        }

        return $slices;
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

        if ($period->ends_on->gt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                'period' => "Cannot close \"{$period->name}\" before its end date ({$period->ends_on->toDateString()}).",
            ]);
        }

        $hasEarlierOpen = FinanceFiscalPeriod::query()
            ->where('status', FiscalPeriodStatus::Open->value)
            ->whereDate('ends_on', '<', $period->starts_on)
            ->exists();

        if ($hasEarlierOpen) {
            throw ValidationException::withMessages([
                'period' => 'Close earlier open fiscal periods before closing this period.',
            ]);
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

        $period->loadMissing('fiscalYearRecord');
        if ($period->fiscalYearRecord?->isClosed()) {
            throw ValidationException::withMessages([
                'period' => "Reopen fiscal year \"{$period->fiscalYearRecord->name}\" before reopening this period.",
            ]);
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
     * Save or clear cost center budgets for an open fiscal period.
     *
     * @param  list<array{cost_center_id: int, budget_amount: float|int|string|null}>  $entries
     */
    public function syncPeriodBudgets(FinanceFiscalPeriod $period, array $entries, User $actor): void
    {
        if ($period->isClosed()) {
            throw ValidationException::withMessages([
                'period' => 'Cannot modify budgets for a closed fiscal period.',
            ]);
        }

        DB::transaction(function () use ($period, $entries, $actor): void {
            $costCenters = FinanceCostCenter::query()
                ->whereIn('id', array_column($entries, 'cost_center_id'))
                ->get(['id', 'currency'])
                ->keyBy('id');

            $saved = 0;

            foreach ($entries as $entry) {
                $ccId = (int) $entry['cost_center_id'];
                /** @var FinanceCostCenter|null $cc */
                $cc = $costCenters->get($ccId);
                if ($cc === null) {
                    continue;
                }

                $raw = $entry['budget_amount'] ?? null;
                if ($raw === null || $raw === '') {
                    FinanceCostCenterBudget::query()
                        ->where('fiscal_period_id', $period->id)
                        ->where('cost_center_id', $ccId)
                        ->delete();

                    continue;
                }

                FinanceCostCenterBudget::query()->updateOrCreate(
                    [
                        'fiscal_period_id' => $period->id,
                        'cost_center_id' => $ccId,
                    ],
                    [
                        'budget_amount' => round((float) $raw, 2),
                        'currency' => $cc->currency ?: 'ETB',
                        'created_by' => $actor->getKey(),
                    ],
                );
                $saved++;
            }

            $this->audit->record('finance_fiscal_period.budgets_updated', $period, null, ['budget_count' => $saved], null, $actor);
        });
    }

    /**
     * Copy all cost center budgets from the most recent prior fiscal period that has budgets.
     */
    public function copyBudgetsFromPreviousPeriod(FinanceFiscalPeriod $targetPeriod, User $actor): int
    {
        if ($targetPeriod->isClosed()) {
            throw ValidationException::withMessages([
                'period' => 'Cannot modify budgets for a closed fiscal period.',
            ]);
        }

        $previousPeriod = $this->findPreviousPeriodWithBudgets($targetPeriod);
        if ($previousPeriod === null) {
            throw ValidationException::withMessages([
                'period' => 'No prior fiscal period with budgets was found to copy from.',
            ]);
        }

        return DB::transaction(function () use ($targetPeriod, $previousPeriod, $actor): int {
            $sourceBudgets = FinanceCostCenterBudget::query()
                ->where('fiscal_period_id', $previousPeriod->id)
                ->get();

            foreach ($sourceBudgets as $source) {
                FinanceCostCenterBudget::query()->updateOrCreate(
                    [
                        'fiscal_period_id' => $targetPeriod->id,
                        'cost_center_id' => $source->cost_center_id,
                    ],
                    [
                        'budget_amount' => $source->budget_amount,
                        'currency' => $source->currency ?: 'ETB',
                        'notes' => "Copied from {$previousPeriod->name}",
                        'created_by' => $actor->getKey(),
                    ],
                );
            }

            $this->audit->record(
                'finance_fiscal_period.budgets_copied',
                $targetPeriod,
                null,
                ['from_period_id' => $previousPeriod->id, 'count' => $sourceBudgets->count()],
                null,
                $actor,
            );

            return $sourceBudgets->count();
        });
    }

    public function findPreviousPeriodWithBudgets(FinanceFiscalPeriod $period): ?FinanceFiscalPeriod
    {
        return FinanceFiscalPeriod::query()
            ->whereDate('ends_on', '<', $period->starts_on)
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('finance_cost_center_budgets')
                    ->whereColumn('finance_cost_center_budgets.fiscal_period_id', 'finance_fiscal_periods.id');
            })
            ->orderByDesc('ends_on')
            ->first();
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
