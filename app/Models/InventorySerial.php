<?php

namespace App\Models;

use App\Enums\ItemCondition;
use App\Enums\ItemStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['item_id', 'warehouse_id', 'receipt_id', 'receipt_item_id', 'asset_tag', 'serial_number', 'condition', 'status', 'notes'])]
class InventorySerial extends Model
{
    protected $table = 'inventory_serials';

    protected function casts(): array
    {
        return ['condition' => ItemCondition::class, 'status' => ItemStatus::class];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(ProcurementReceipt::class, 'receipt_id');
    }

    public function receiptItem(): BelongsTo
    {
        return $this->belongsTo(ProcurementReceiptItem::class, 'receipt_item_id');
    }
}
