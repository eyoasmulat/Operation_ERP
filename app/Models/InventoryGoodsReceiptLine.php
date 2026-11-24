<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Goods Receipt Line Item
 */
#[Fillable([
    'receipt_id',
    'item_id',
    'location_id',
    'quantity',
    'unit_cost',
    'batch_no',
    'expires_at',
    'serial_numbers',
    'notes',
])]
class InventoryGoodsReceiptLine extends Model
{
    use Audited, HasFactory;

    protected $table = 'inventory_goods_receipt_lines';

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'expires_at' => 'date',
            'serial_numbers' => 'array',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(InventoryGoodsReceipt::class, 'receipt_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }

    public function getSubtotalAttribute(): string
    {
        return bcmul((string) $this->quantity, (string) $this->unit_cost, 4);
    }
}
