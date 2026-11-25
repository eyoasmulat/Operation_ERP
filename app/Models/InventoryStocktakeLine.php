<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'stocktake_id',
    'item_id',
    'location_id',
    'batch_id',
    'expected_qty',
    'counted_qty',
    'variance',
    'reason',
])]
class InventoryStocktakeLine extends Model
{
    use Audited, HasFactory;

    protected $table = 'inventory_stocktake_lines';

    protected function casts(): array
    {
        return [
            'expected_qty' => 'decimal:4',
            'counted_qty' => 'decimal:4',
            'variance' => 'decimal:4',
        ];
    }

    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(InventoryStocktake::class, 'stocktake_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'batch_id');
    }
}
