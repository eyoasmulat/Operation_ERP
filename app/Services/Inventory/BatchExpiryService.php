<?php

namespace App\Services\Inventory;

use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryStockLevel;
use App\Models\InventoryWarehouse;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;


class BatchExpiryService
{
    /**
     * Returns active batches expiring within the specified number of days.
     *
     * @return Collection<int, InventoryBatch>
     */
    public function getExpiringBatches(int $daysThreshold = 30, ?int $warehouseId = null): Collection
    {
        $thresholdDate = Carbon::now()->addDays($daysThreshold);

        $query = InventoryBatch::query()
            ->with(['item'])
            ->whereNotNull('expires_at')
            ->where('expires_at', '>=', Carbon::now()->toDateString())
            ->where('expires_at', '<=', $thresholdDate->toDateString())
            ->orderBy('expires_at', 'asc');

        if ($warehouseId) {
            $query->whereHas('stockLevels', function ($q) use ($warehouseId) {
                $q->where('warehouse_id', $warehouseId)
                    ->where('quantity_on_hand', '>', 0);
            });
        }

        return $query->get();
    }

    /**
     * Returns all expired batches currently holding physical stock.
     *
     * @return Collection<int, InventoryBatch>
     */
    public function getExpiredBatches(?int $warehouseId = null): Collection
    {
        $query = InventoryBatch::query()
            ->with(['item'])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', Carbon::now()->toDateString())
            ->orderBy('expires_at', 'asc');

        if ($warehouseId) {
            $query->whereHas('stockLevels', function ($q) use ($warehouseId) {
                $q->where('warehouse_id', $warehouseId)
                    ->where('quantity_on_hand', '>', 0);
            });
        }

        return $query->get();
    }

    /**
     * Returns available batches for an item in a warehouse sorted by FEFO (earliest expiry first).
     *
     * @return Collection<int, InventoryBatch>
     */
    public function getFefoAvailableBatches(InventoryItem $item, InventoryWarehouse $warehouse): Collection
    {
        return InventoryBatch::query()
            ->where('item_id', $item->id)
            ->whereHas('stockLevels', function ($q) use ($warehouse) {
                $q->where('warehouse_id', $warehouse->id)
                    ->where('quantity_on_hand', '>', 0);
            })
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END, expires_at ASC')
            ->get();
    }
}
