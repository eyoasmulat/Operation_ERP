<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'adjustment_no',
    'item_id',
    'warehouse_id',
    'system_quantity',
    'counted_quantity',
    'difference',
    'reason',
    'notes',
    'adjusted_by',
    'adjusted_at',
    'movement_id',
])]
class InventoryAdjustment extends Model
{
    protected $table = 'inventory_adjustments';

    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'warehouse_id' => 'integer',
            'system_quantity' => 'decimal:4',
            'counted_quantity' => 'decimal:4',
            'difference' => 'decimal:4',
            'adjusted_by' => 'integer',
            'adjusted_at' => 'date',
            'movement_id' => 'integer',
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

    public function adjuster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(InventoryStockMovement::class, 'movement_id');
    }
}
