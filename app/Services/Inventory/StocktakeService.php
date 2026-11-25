<?php

namespace App\Services\Inventory;

use App\Enums\DocumentStatus;
use App\Models\InventoryItem;
use App\Models\InventoryStockLevel;
use App\Models\InventoryStocktake;
use App\Models\InventoryStocktakeLine;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\IdSequenceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;


class StocktakeService
{
    public function __construct(
        protected readonly StockMovementService $stockMovementService,
        protected readonly IdSequenceService $idSequenceService
    ) {
    }


    public function initiateStocktake(
        InventoryWarehouse $warehouse,
        User $creator,
        string $scope = 'full',
        ?int $categoryId = null,
        ?int $locationId = null,
        ?string $notes = null
    ): InventoryStocktake {
        return DB::transaction(function () use ($warehouse, $creator, $scope, $categoryId, $locationId, $notes) {
            $countNo = $this->generateCountNumber();

            $stocktake = InventoryStocktake::create([
                'count_no' => $countNo,
                'warehouse_id' => $warehouse->id,
                'scope' => $scope,
                'status' => DocumentStatus::InProgress,
                'created_by' => $creator->id,
                'notes' => $notes,
            ]);

            $levelsQuery = InventoryStockLevel::query()
                ->where('warehouse_id', $warehouse->id);

            if ($locationId) {
                $levelsQuery->where('location_id', $locationId);
            }

            if ($categoryId) {
                $levelsQuery->whereHas('item', fn($q) => $q->where('category_id', $categoryId));
            }

            $levels = $levelsQuery->get();

            foreach ($levels as $level) {
                InventoryStocktakeLine::create([
                    'stocktake_id' => $stocktake->id,
                    'item_id' => $level->item_id,
                    'location_id' => $level->location_id,
                    'batch_id' => $level->batch_id,
                    'expected_qty' => $level->quantity_on_hand,
                    'counted_qty' => null,
                    'variance' => null,
                ]);
            }

            return $stocktake->load(['lines.item', 'warehouse', 'creator']);
        });
    }

    /**
     * Records physical count entries and calculates variances.
     *
     * @param array<int, array{line_id: int, counted_qty: string|float, reason?: string|null}> $counts
     */
    public function recordCounts(InventoryStocktake $stocktake, array $counts, User $counter): InventoryStocktake
    {
        if (!$stocktake->isInProgress()) {
            throw new InvalidArgumentException('Counts can only be recorded for stocktakes in progress.');
        }

        return DB::transaction(function () use ($stocktake, $counts) {
            foreach ($counts as $countData) {
                $line = InventoryStocktakeLine::where('stocktake_id', $stocktake->id)
                    ->where('id', $countData['line_id'])
                    ->firstOrFail();

                $counted = (string) $countData['counted_qty'];
                $expected = (string) $line->expected_qty;
                $variance = bcsub($counted, $expected, CostingService::PRECISION);

                $line->update([
                    'counted_qty' => $counted,
                    'variance' => $variance,
                    'reason' => $countData['reason'] ?? $line->reason,
                ]);
            }

            $stocktake->update([
                'status' => DocumentStatus::Completed,
                'counted_at' => now(),
            ]);

            return $stocktake->fresh(['lines.item', 'warehouse']);
        });
    }

    /**
     * Approves count variances and posts atomic ledger adjustments for all discrepancies.
     */
    public function approveAndPost(InventoryStocktake $stocktake, User $approver): InventoryStocktake
    {
        if (!$stocktake->isCompleted()) {
            throw new InvalidArgumentException('Only completed stocktakes with recorded counts can be approved.');
        }

        return DB::transaction(function () use ($stocktake, $approver) {
            $stocktake->load(['lines.item', 'warehouse']);

            foreach ($stocktake->lines as $line) {
                $variance = (float) $line->variance;

                // Only post adjustments for lines with non-zero variance
                if ($variance !== 0.0) {
                    $this->stockMovementService->recordAdjustment(
                        item: $line->item,
                        warehouse: $stocktake->warehouse,
                        varianceQty: $line->variance,
                        performer: $approver,
                        location: $line->location,
                        batch: $line->batch,
                        reference: $stocktake,
                        reason: $line->reason ?? "Physical Stocktake {$stocktake->count_no} adjustment",
                        approver: $approver,
                        movedAt: now()
                    );
                }
            }

            $stocktake->update([
                'status' => DocumentStatus::Approved,
                'approved_by' => $approver->id,
                'approved_at' => now(),
            ]);

            return $stocktake->fresh(['lines.item', 'movements', 'approver']);
        });
    }

    protected function generateCountNumber(): string
    {
        try {
            return $this->idSequenceService->next('inventory_stocktake');
        } catch (\Throwable) {
            return 'STK-' . now()->format('Y') . '-' . str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }
    }
}
