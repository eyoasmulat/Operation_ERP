<?php

namespace App\Support;

use App\Enums\ItemStatus;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;

final class InventoryCatalog
{
    /**
     * Return central Item Catalog options for Procurement and Inventory forms.
     *
     * @return list<array<string, mixed>>
     */
    public static function options(): array
    {
        return InventoryItem::query()
            ->with(['warehouse:id,code,name', 'category:id,name,code,track_individually'])
            ->where('item_status', '!=', ItemStatus::Disposed->value)
            ->orderBy('name')
            ->orderBy('code')
            ->get()
            ->map(fn (InventoryItem $item): array => [
                'id' => $item->id,
                'code' => $item->code,
                'name' => $item->name,
                'label' => "{$item->code} — {$item->name}",
                'sublabel' => trim(($item->warehouse?->name ?? '').' · '.$item->unit, ' ·'),
                'unit' => $item->unit,
                'warehouse_id' => $item->warehouse_id,
                'warehouse_name' => $item->warehouse?->name ?? '—',
                'quantity' => (float) $item->quantity,
                'reserved_quantity' => (float) $item->reserved_quantity,
                'available_quantity' => (float) $item->availableQuantity(),
                'reorder_level' => (float) $item->reorder_level,
                'max_stock_level' => $item->max_stock_level !== null ? (float) $item->max_stock_level : null,
                'track_individually' => (bool) $item->category?->track_individually,
            ])
            ->all();
    }

    /**
     * Resolve an InventoryItem row for a target warehouse using its shared product_key.
     * If a quantity-based item does not exist in that warehouse yet, clone a 0-qty record.
     */
    public static function resolveForWarehouse(InventoryItem $source, int $warehouseId): InventoryItem
    {
        if ((int) $source->warehouse_id === $warehouseId) {
            return $source;
        }

        $existing = InventoryItem::query()
            ->where('product_key', $source->product_key)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        InventoryWarehouse::query()->findOrFail($warehouseId);

        return InventoryItem::create([
            'product_key' => $source->product_key,
            'name' => $source->name,
            'description' => $source->description,
            'brand' => $source->brand,
            'category_id' => $source->category_id,
            'material_type_id' => $source->material_type_id,
            'warehouse_id' => $warehouseId,
            'unit' => $source->unit,
            'quantity' => 0,
            'reserved_quantity' => 0,
            'reorder_level' => $source->reorder_level,
            'max_stock_level' => $source->max_stock_level,
            'expiry_date' => $source->expiry_date,
            'item_status' => ItemStatus::Available,
        ]);
    }
}
