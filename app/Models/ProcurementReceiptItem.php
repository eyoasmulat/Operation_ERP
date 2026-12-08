<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementReceiptItem extends Model
{
    protected $fillable = [
        'receipt_id',
        'purchase_order_item_id',
        'quantity_received',
        'quantity_delivered',
        'quantity_rejected',
        'condition_notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity_received' => 'decimal:2',
            'quantity_delivered' => 'decimal:2',
            'quantity_rejected' => 'decimal:2',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(ProcurementReceipt::class, 'receipt_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(ProcurementOrderItem::class, 'purchase_order_item_id');
    }

    public function serials(): HasMany
    {
        return $this->hasMany(InventorySerial::class, 'receipt_item_id');
    }
}
