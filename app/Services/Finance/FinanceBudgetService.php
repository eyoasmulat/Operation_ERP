<?php

namespace App\Services\Finance;

use App\Enums\Finance\BudgetBatchStatus;
use App\Models\FinanceBudgetAllocation;
use App\Models\FinanceBudgetBatch;
use App\Models\FinanceCostCenter;
use App\Models\FinanceFiscalYear;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceBudgetService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(array $data, User $actor): FinanceBudgetBatch
    {
        return DB::transaction(function () use ($data, $actor): FinanceBudgetBatch {
            [$startsOn, $endsOn, $fiscalYear] = $this->validateWindow($data);

            $batch = FinanceBudgetBatch::query()->create([
                'budget_number' => $this->ids->next('finance_budget_batch'),
                'name' => trim((string) $data['name']),
                'fiscal_year_id' => $fiscalYear?->id,
                'duration_months' => isset($data['duration_months']) && $data['duration_months'] !== '' && $data['duration_months'] !== null
                    ? (int) $data['duration_months']
                    : null,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
                'status' => BudgetBatchStatus::Draft->value,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'created_by' => $actor->getKey(),
            ]);

            $this->syncAllocations($batch, $data['allocations']);

            return $batch->fresh(['allocations.costCenter', 'fiscalYear']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(FinanceBudgetBatch $batch, array $data): FinanceBudgetBatch
    {
        return DB::transaction(function () use ($batch, $data): FinanceBudgetBatch {
            $locked = FinanceBudgetBatch::query()->lockForUpdate()->findOrFail($batch->id);

            if ($locked->isPosted()) {
                throw ValidationException::withMessages([
                    'budget' => 'Posted budgets are permanently locked and cannot be modified.',
                ]);
            }

            [$startsOn, $endsOn, $fiscalYear] = $this->validateWindow($data);

            $locked->update([
                'name' => trim((string) $data['name']),
                'fiscal_year_id' => $fiscalYear?->id,
                'duration_months' => isset($data['duration_months']) && $data['duration_months'] !== '' && $data['duration_months'] !== null
                    ? (int) $data['duration_months']
                    : null,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'currency' => strtoupper(trim((string) ($data['currency'] ?? $locked->currency ?? 'ETB'))),
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
            ]);

            $this->syncAllocations($locked, $data['allocations']);

            return $locked->fresh(['allocations.costCenter', 'fiscalYear']);
        });
    }

    public function deleteDraft(FinanceBudgetBatch $batch, User $actor): void
    {
        DB::transaction(function () use ($batch, $actor): void {
            $locked = FinanceBudgetBatch::query()->lockForUpdate()->findOrFail($batch->id);

            if ($locked->isPosted()) {
                throw ValidationException::withMessages([
                    'budget' => 'Posted budgets are permanently locked and cannot be deleted.',
                ]);
            }

            $snapshot = [
                'budget_number' => $locked->budget_number,
                'name' => $locked->name,
                'total_amount' => (float) $locked->total_amount,
            ];

            $this->audit->record(
                'finance_budget_batch.deleted',
                $locked,
                $snapshot,
                null,
                null,
                $actor,
            );

            $locked->delete();
        });
    }

    /**
     * Permanently post and lock a draft budget batch. Once posted, no edits or deletions are permitted.
     */
    public function post(FinanceBudgetBatch $batch, User $actor): FinanceBudgetBatch
    {
        return DB::transaction(function () use ($batch, $actor): FinanceBudgetBatch {
            $locked = FinanceBudgetBatch::query()
                ->lockForUpdate()
                ->with(['allocations.costCenter', 'fiscalYear'])
                ->findOrFail($batch->id);

            if ($locked->isPosted()) {
                throw ValidationException::withMessages([
                    'budget' => 'This budget is already posted and locked.',
                ]);
            }

            if ($locked->fiscalYear !== null && $locked->fiscalYear->isClosed()) {
                throw ValidationException::withMessages([
                    'budget' => "Fiscal year \"{$locked->fiscalYear->name}\" is closed; budgets cannot be posted into it.",
                ]);
            }

            if ($locked->allocations->isEmpty() || (float) $locked->total_amount <= 0) {
                throw ValidationException::withMessages([
                    'allocations' => 'Enter a positive budget amount for at least one cost center before posting.',
                ]);
            }

            // Guard against overlapping posted budgets for any of the same cost centers.
            $costCenterIds = $locked->allocations->pluck('cost_center_id')->all();
            $conflict = FinanceBudgetAllocation::query()
                ->join('finance_budget_batches', 'finance_budget_batches.id', '=', 'finance_budget_allocations.budget_batch_id')
                ->where('finance_budget_batches.status', BudgetBatchStatus::Posted->value)
                ->where('finance_budget_batches.id', '!=', $locked->id)
                ->whereIn('finance_budget_allocations.cost_center_id', $costCenterIds)
                ->whereDate('finance_budget_batches.starts_on', '<=', $locked->ends_on->toDateString())
                ->whereDate('finance_budget_batches.ends_on', '>=', $locked->starts_on->toDateString())
                ->select([
                    'finance_budget_allocations.cost_center_id',
                    'finance_budget_batches.budget_number',
                    'finance_budget_batches.name',
                    'finance_budget_batches.starts_on',
                    'finance_budget_batches.ends_on',
                ])
                ->first();

            if ($conflict !== null) {
                $cc = FinanceCostCenter::query()->find($conflict->cost_center_id);
                $ccLabel = $cc ? "{$cc->code} ({$cc->name})" : "Cost Center #{$conflict->cost_center_id}";

                throw ValidationException::withMessages([
                    'budget' => "{$ccLabel} already has a posted budget ({$conflict->budget_number}: {$conflict->name}) overlapping {$locked->starts_on->toDateString()} → {$locked->ends_on->toDateString()}.",
                ]);
            }

            $locked->update([
                'status' => BudgetBatchStatus::Posted->value,
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ]);

            $this->audit->record(
                'finance_budget_batch.posted',
                $locked,
                ['status' => BudgetBatchStatus::Draft->value],
                [
                    'status' => BudgetBatchStatus::Posted->value,
                    'total_amount' => (float) $locked->total_amount,
                    'starts_on' => $locked->starts_on->toDateString(),
                    'ends_on' => $locked->ends_on->toDateString(),
                    'posted_by' => $actor->getKey(),
                ],
                null,
                $actor,
            );

            return $locked->fresh(['allocations.costCenter', 'poster', 'fiscalYear']);
        });
    }

    /**
     * Sum posted budget allocations per cost center for a fiscal year (or date range).
     *
     * @return array<int, float> Map of cost_center_id => posted_budget_total
     */
    public function postedTotalsByCostCenter(?int $fiscalYearId = null, ?string $startsOn = null, ?string $endsOn = null): array
    {
        $query = FinanceBudgetAllocation::query()
            ->join('finance_budget_batches', 'finance_budget_batches.id', '=', 'finance_budget_allocations.budget_batch_id')
            ->where('finance_budget_batches.status', BudgetBatchStatus::Posted->value);

        if ($fiscalYearId !== null) {
            $year = FinanceFiscalYear::query()->find($fiscalYearId);
            if ($year !== null) {
                $query->where(function ($q) use ($year): void {
                    $q->where('finance_budget_batches.fiscal_year_id', $year->id)
                        ->orWhere(function ($sub) use ($year): void {
                            $sub->whereNull('finance_budget_batches.fiscal_year_id')
                                ->whereDate('finance_budget_batches.starts_on', '<=', $year->ends_on->toDateString())
                                ->whereDate('finance_budget_batches.ends_on', '>=', $year->starts_on->toDateString());
                        });
                });
            }
        } elseif ($startsOn !== null && $endsOn !== null) {
            $query->whereDate('finance_budget_batches.starts_on', '<=', $endsOn)
                ->whereDate('finance_budget_batches.ends_on', '>=', $startsOn);
        }

        return $query
            ->groupBy('finance_budget_allocations.cost_center_id')
            ->selectRaw('finance_budget_allocations.cost_center_id, SUM(finance_budget_allocations.budget_amount) as total_budget')
            ->pluck('total_budget', 'cost_center_id')
            ->map(fn ($v): float => round((float) $v, 2))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string, 2: ?FinanceFiscalYear}
     */
    private function validateWindow(array $data): array
    {
        $startsOn = CarbonImmutable::parse((string) $data['starts_on'])->toDateString();
        $endsOn = CarbonImmutable::parse((string) $data['ends_on'])->toDateString();

        if ($endsOn < $startsOn) {
            throw ValidationException::withMessages([
                'ends_on' => 'End date must be on or after the start date.',
            ]);
        }

        $fiscalYear = ! empty($data['fiscal_year_id'])
            ? FinanceFiscalYear::query()->findOrFail((int) $data['fiscal_year_id'])
            : null;

        if ($fiscalYear !== null) {
            if ($fiscalYear->isClosed()) {
                throw ValidationException::withMessages([
                    'fiscal_year_id' => "Fiscal year \"{$fiscalYear->name}\" is closed.",
                ]);
            }

            if ($startsOn < $fiscalYear->starts_on->toDateString() || $endsOn > $fiscalYear->ends_on->toDateString()) {
                throw ValidationException::withMessages([
                    'starts_on' => "Budget dates must fall within {$fiscalYear->name} ({$fiscalYear->starts_on->toDateString()} → {$fiscalYear->ends_on->toDateString()}).",
                ]);
            }
        }

        return [$startsOn, $endsOn, $fiscalYear];
    }

    /**
     * @param  list<array<string, mixed>>  $allocations
     */
    private function syncAllocations(FinanceBudgetBatch $batch, array $allocations): void
    {
        $batch->allocations()->delete();

        $total = 0.0;
        $inserted = 0;

        foreach ($allocations as $row) {
            $amount = isset($row['budget_amount']) && $row['budget_amount'] !== '' && $row['budget_amount'] !== null
                ? round((float) $row['budget_amount'], 2)
                : 0.0;

            if ($amount <= 0) {
                continue;
            }

            FinanceBudgetAllocation::query()->create([
                'budget_batch_id' => $batch->id,
                'cost_center_id' => (int) $row['cost_center_id'],
                'budget_amount' => $amount,
                'notes' => isset($row['notes']) ? trim((string) $row['notes']) ?: null : null,
            ]);

            $total = round($total + $amount, 2);
            $inserted++;
        }

        if ($inserted === 0) {
            throw ValidationException::withMessages([
                'allocations' => 'Enter a positive budget amount for at least one cost center.',
            ]);
        }

        $batch->update([
            'total_amount' => $total,
        ]);
    }
}
