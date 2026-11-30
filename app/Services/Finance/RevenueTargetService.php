<?php

namespace App\Services\Finance;

use App\Enums\Finance\BudgetBatchStatus;
use App\Enums\Finance\InvoiceStatus;
use App\Models\FinanceInvoice;
use App\Models\Opportunity;
use App\Models\RevenueTargetAllocation;
use App\Models\RevenueTargetBatch;
use App\Models\User;
use App\Services\IdSequenceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RevenueTargetService
{
    public function __construct(
        private readonly IdSequenceService $ids,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(array $data, User $actor): RevenueTargetBatch
    {
        return DB::transaction(function () use ($data, $actor): RevenueTargetBatch {
            [$startsOn, $endsOn, $durationMonths] = $this->resolveWindow($data);
            $allocations = $this->normalizeAllocations((array) ($data['allocations'] ?? []));
            $totalTarget = round(array_sum(array_column($allocations, 'target_amount')), 2);

            $batch = RevenueTargetBatch::query()->create([
                'target_number' => $this->ids->next('revenue_target_batch'),
                'name' => trim((string) $data['name']),
                'fiscal_year_id' => ! empty($data['fiscal_year_id']) ? (int) $data['fiscal_year_id'] : null,
                'duration_months' => $durationMonths,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
                'total_target' => $totalTarget,
                'status' => BudgetBatchStatus::Draft->value,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'created_by' => $actor->getKey(),
            ]);

            foreach ($allocations as $row) {
                RevenueTargetAllocation::query()->create([
                    'target_batch_id' => $batch->id,
                    ...$row,
                ]);
            }

            return $batch->load(['allocations.organizationalUnit', 'fiscalYear']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(RevenueTargetBatch $batch, array $data): RevenueTargetBatch
    {
        return DB::transaction(function () use ($batch, $data): RevenueTargetBatch {
            $locked = RevenueTargetBatch::query()->lockForUpdate()->findOrFail($batch->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'target' => 'Posted revenue targets are immutable and cannot be edited.',
                ]);
            }

            [$startsOn, $endsOn, $durationMonths] = $this->resolveWindow($data);
            $allocations = $this->normalizeAllocations((array) ($data['allocations'] ?? []));
            $totalTarget = round(array_sum(array_column($allocations, 'target_amount')), 2);

            $locked->update([
                'name' => trim((string) $data['name']),
                'fiscal_year_id' => ! empty($data['fiscal_year_id']) ? (int) $data['fiscal_year_id'] : null,
                'duration_months' => $durationMonths,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'currency' => strtoupper(trim((string) ($data['currency'] ?? $locked->currency))),
                'total_target' => $totalTarget,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
            ]);

            $locked->allocations()->delete();
            foreach ($allocations as $row) {
                RevenueTargetAllocation::query()->create([
                    'target_batch_id' => $locked->id,
                    ...$row,
                ]);
            }

            return $locked->load(['allocations.organizationalUnit', 'fiscalYear']);
        });
    }

    public function post(RevenueTargetBatch $batch, User $actor): RevenueTargetBatch
    {
        return DB::transaction(function () use ($batch, $actor): RevenueTargetBatch {
            $locked = RevenueTargetBatch::query()->lockForUpdate()->with('allocations')->findOrFail($batch->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'target' => 'This revenue target batch is already posted and locked.',
                ]);
            }

            if ($locked->allocations->isEmpty() || (float) $locked->total_target <= 0) {
                throw ValidationException::withMessages([
                    'allocations' => 'Add at least one team allocation with a positive target amount before posting.',
                ]);
            }

            $locked->update([
                'status' => BudgetBatchStatus::Posted->value,
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ]);

            return $locked->fresh(['allocations.organizationalUnit', 'fiscalYear', 'poster']);
        });
    }

    public function deleteDraft(RevenueTargetBatch $batch): void
    {
        DB::transaction(function () use ($batch): void {
            $locked = RevenueTargetBatch::query()->lockForUpdate()->findOrFail($batch->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'target' => 'Posted revenue targets are immutable and cannot be deleted.',
                ]);
            }

            $locked->delete();
        });
    }

    /**
     * Compute live Target vs. Won Revenue vs. Finance Invoiced & Collected scorecard
     * for every team allocation in a target batch.
     *
     * @return array{
     *     rows: list<array{
     *         allocation_id: int,
     *         organizational_unit_id: int,
     *         team_name: string,
     *         team_code: ?string,
     *         deal_type: string,
     *         target_amount: float,
     *         won_count: int,
     *         won_revenue: float,
     *         variance: float,
     *         achievement_pct: float,
     *         invoiced_amount: float,
     *         collected_amount: float,
     *         notes: ?string,
     *     }>,
     *     totals: array{
     *         target_amount: float,
     *         won_count: int,
     *         won_revenue: float,
     *         variance: float,
     *         achievement_pct: float,
     *         invoiced_amount: float,
     *         collected_amount: float,
     *     }
     * }
     */
    public function scorecard(RevenueTargetBatch $batch): array
    {
        $batch->loadMissing('allocations.organizationalUnit');

        $startDate = $batch->starts_on->toDateString();
        $endDate = $batch->ends_on->toDateString();

        $rows = [];
        $totTarget = 0.0;
        $totWonCount = 0;
        $totWonRev = 0.0;
        $totInvoiced = 0.0;
        $totCollected = 0.0;

        foreach ($batch->allocations as $alloc) {
            $oppQuery = Opportunity::query()
                ->whereNotNull('won_at')
                ->where('organizational_unit_id', $alloc->organizational_unit_id)
                ->where(function ($q) use ($startDate, $endDate): void {
                    $q->whereBetween('actual_close_date', [$startDate, $endDate])
                        ->orWhere(function ($q2) use ($startDate, $endDate): void {
                            $q2->whereNull('actual_close_date')
                                ->whereDate('won_at', '>=', $startDate)
                                ->whereDate('won_at', '<=', $endDate);
                        });
                });

            if (in_array($alloc->deal_type, ['commercial', 'tender'], true)) {
                $oppQuery->where('deal_type', $alloc->deal_type);
            }

            $oppIds = (clone $oppQuery)->pluck('id')->all();
            $wonCount = count($oppIds);
            $wonRevenue = round((float) (clone $oppQuery)->sum('estimated_amount'), 2);

            $invoiced = 0.0;
            $collected = 0.0;

            if ($oppIds !== []) {
                $invoiceSummary = FinanceInvoice::query()
                    ->whereIn('opportunity_id', $oppIds)
                    ->where('status', '!=', InvoiceStatus::Void->value)
                    ->selectRaw('COALESCE(SUM(total), 0) as total_invoiced, COALESCE(SUM(amount_paid), 0) as total_collected')
                    ->first();

                $invoiced = round((float) ($invoiceSummary->total_invoiced ?? 0), 2);
                $collected = round((float) ($invoiceSummary->total_collected ?? 0), 2);
            }

            $targetAmount = round((float) $alloc->target_amount, 2);
            $variance = round($wonRevenue - $targetAmount, 2);
            $achievementPct = $targetAmount > 0 ? round(($wonRevenue / $targetAmount) * 100, 1) : 0.0;

            $rows[] = [
                'allocation_id' => $alloc->id,
                'organizational_unit_id' => $alloc->organizational_unit_id,
                'team_name' => $alloc->organizationalUnit?->name ?? 'Unknown Team',
                'team_code' => $alloc->organizationalUnit?->code,
                'deal_type' => $alloc->deal_type,
                'target_amount' => $targetAmount,
                'won_count' => $wonCount,
                'won_revenue' => $wonRevenue,
                'variance' => $variance,
                'achievement_pct' => $achievementPct,
                'invoiced_amount' => $invoiced,
                'collected_amount' => $collected,
                'notes' => $alloc->notes,
            ];

            $totTarget += $targetAmount;
            $totWonCount += $wonCount;
            $totWonRev += $wonRevenue;
            $totInvoiced += $invoiced;
            $totCollected += $collected;
        }

        $totTarget = round($totTarget, 2);
        $totWonRev = round($totWonRev, 2);

        return [
            'rows' => $rows,
            'totals' => [
                'target_amount' => $totTarget,
                'won_count' => $totWonCount,
                'won_revenue' => $totWonRev,
                'variance' => round($totWonRev - $totTarget, 2),
                'achievement_pct' => $totTarget > 0 ? round(($totWonRev / $totTarget) * 100, 1) : 0.0,
                'invoiced_amount' => round($totInvoiced, 2),
                'collected_amount' => round($totCollected, 2),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: ?int}
     */
    private function resolveWindow(array $data): array
    {
        $startsOn = CarbonImmutable::parse((string) $data['starts_on'])->startOfDay();
        $durationRaw = $data['duration_months'] ?? null;
        $durationMonths = ($durationRaw !== null && $durationRaw !== '' && (int) $durationRaw > 0)
            ? (int) $durationRaw
            : null;

        if ($durationMonths !== null) {
            $endsOn = $startsOn->addMonthsNoOverflow($durationMonths)->subDay();
        } else {
            if (empty($data['ends_on'])) {
                throw ValidationException::withMessages([
                    'ends_on' => 'End date is required for a custom date range.',
                ]);
            }
            $endsOn = CarbonImmutable::parse((string) $data['ends_on'])->startOfDay();
        }

        if ($endsOn->lt($startsOn)) {
            throw ValidationException::withMessages([
                'ends_on' => 'End date must be on or after the start date.',
            ]);
        }

        return [$startsOn, $endsOn, $durationMonths];
    }

    /**
     * @param  array<int, mixed>  $raw
     * @return list<array{organizational_unit_id: int, deal_type: string, target_amount: float, notes: ?string}>
     */
    private function normalizeAllocations(array $raw): array
    {
        $seen = [];
        $rows = [];

        foreach ($raw as $index => $item) {
            if (! is_array($item)) {
                continue;
            }
            $unitId = (int) ($item['organizational_unit_id'] ?? 0);
            $dealType = in_array((string) ($item['deal_type'] ?? 'all'), ['all', 'commercial', 'tender'], true)
                ? (string) $item['deal_type']
                : 'all';
            $amount = round((float) ($item['target_amount'] ?? 0), 2);

            if ($unitId <= 0 || $amount <= 0) {
                continue;
            }

            $key = "{$unitId}:{$dealType}";
            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    "allocations.{$index}.organizational_unit_id" => 'Duplicate team + deal type row in the same revenue target batch.',
                ]);
            }
            $seen[$key] = true;

            $rows[] = [
                'organizational_unit_id' => $unitId,
                'deal_type' => $dealType,
                'target_amount' => $amount,
                'notes' => isset($item['notes']) ? trim((string) $item['notes']) ?: null : null,
            ];
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                'allocations' => 'Add at least one team revenue target with an amount greater than zero.',
            ]);
        }

        return $rows;
    }
}
