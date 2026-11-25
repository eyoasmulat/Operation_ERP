<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'item_id',
    'warehouse_id',
    'location_id',
    'batch_id',
    'quantity_on_hand',
    'quantity_reserved',
    'average_cost',
])]
class InventoryStockLevel extends Model
{
    use Audited, HasFactory;

    protected $table = 'inventory_stock_levels';

    protected function casts(): array
    {
        return [
            'quantity_on_hand' => 'decimal:4',
            'quantity_reserved' => 'decimal:4',
            'average_cost' => 'decimal:4',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'batch_id');
    }

    /**
     * Quantity available to be requested or issued.
     */
    public function getAvailableQuantityAttribute(): string
    {
        return bcsub((string) $this->quantity_on_hand, (string) $this->quantity_reserved, 4);
    }
}
