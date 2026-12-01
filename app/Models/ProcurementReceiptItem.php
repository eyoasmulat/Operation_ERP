<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementReceiptItem extends Model
{
    protected $fillable = [
        'receipt_id',
        'purchase_order_item_id',
        'quantity_received',
        'condition_notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity_received' => 'decimal:2',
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
}
