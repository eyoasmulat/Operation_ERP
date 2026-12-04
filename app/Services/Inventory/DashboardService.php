<?php

namespace App\Services\Inventory;

use App\Enums\ItemStatus;
use App\Enums\StockStatus;
use App\Enums\TransferStatus;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    /**
     * Get core KPI metrics for the dashboard.
     */
    public function getKpiMetrics(): array
    {
        $totalItems = InventoryItem::query()->count();

        $totalQuantity = InventoryItem::query()->sum('quantity') ?: 0;
        $reservedQuantity = InventoryItem::query()->sum('reserved_quantity') ?: 0;
        $availablePercentage = $totalQuantity > 0
            ? round((($totalQuantity - $reservedQuantity) / $totalQuantity) * 100, 1)
            : 0;

        $lowStockCount = InventoryItem::query()
            ->whereRaw('reorder_level IS NOT NULL AND quantity <= reorder_level')
            ->count();

        $pendingTransfers = InventoryTransfer::query()
            ->where('status', TransferStatus::Draft)
            ->count();

        return [
            'total_items' => $totalItems,
            'available_percentage' => $availablePercentage,
            'low_stock_count' => $lowStockCount,
            'pending_transfers' => $pendingTransfers,
        ];
    }

    /**
     * Get chart data for category distribution (Pie chart).
     */
    public function getCategoryDistribution(): array
    {
        $data = InventoryItem::query()
            ->select('category_id', DB::raw('SUM(CAST(quantity AS DECIMAL(15,4))) as total_quantity'))
            ->groupBy('category_id')
            ->with('category:id,name')
            ->get();

        return $data->map(fn ($item) => [
            'key' => 'category_'.$item->category_id,
            'label' => $item->category?->name ?? 'Uncategorized',
            'value' => (float) $item->total_quantity,
            'href' => route('inventory.items.index', ['category_id' => $item->category_id]),
        ])->toArray();
    }

    /**
     * Get chart data for warehouse distribution (Horizontal bars).
     */
    public function getWarehouseDistribution(): array
    {
        $data = InventoryItem::query()
            ->select('warehouse_id', DB::raw('COUNT(*) as item_count'))
            ->groupBy('warehouse_id')
            ->with('warehouse:id,name')
            ->get();

        return $data->map(fn ($item) => [
            'key' => 'warehouse_'.$item->warehouse_id,
            'label' => $item->warehouse?->name ?? 'Unknown',
            'value' => (int) $item->item_count,
            'href' => route('inventory.warehouses.show', $item->warehouse_id),
        ])->toArray();
    }

    /**
     * Get chart data for item status distribution (Pie chart).
     */
    public function getItemStatusDistribution(): array
    {
        $data = InventoryItem::query()
            ->select('item_status', DB::raw('COUNT(*) as status_count'))
            ->groupBy('item_status')
            ->get();

        return $data->map(function ($item) {
            /** @var ItemStatus $status */
            $status = $item->item_status;

            return [
                'key' => $status->value,
                'label' => $status->label(),
                'value' => (int) $item->status_count,
                'href' => route('inventory.items.index', ['item_status' => $status->value]),
            ];
        })->toArray();
    }

    /**
     * Get stock status distribution (Out of Stock, Low Stock, In Stock).
     */
    public function getStockStatusDistribution(): array
    {
        $items = InventoryItem::query()
            ->select('id', 'quantity', 'reserved_quantity', 'reorder_level', 'max_stock_level')
            ->get();

        $counts = [
            StockStatus::OutOfStock->value => 0,
            StockStatus::LowStock->value => 0,
            StockStatus::InStock->value => 0,
        ];

        foreach ($items as $item) {
            $counts[$item->stockStatus()->value]++;
        }

        return array_map(fn (StockStatus $status) => [
            'key' => $status->value,
            'label' => $status->label(),
            'value' => $counts[$status->value],
            'href' => route('inventory.items.index'),
        ], [StockStatus::OutOfStock, StockStatus::LowStock, StockStatus::InStock]);
    }
}
