<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementOrderItem extends Model
{
    protected $fillable = [
        'purchase_order_id',
        'requisition_item_id',
        'inventory_item_id',
        'description',
        'quantity_ordered',
        'quantity_received',
        'unit_of_measure',
        'unit_price',
        'tax_rate_id',
        'tax_rate_snapshot',
        'account_id',
        'line_subtotal',
        'line_tax',
        'line_total',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'inventory_item_id' => 'integer',
            'quantity_ordered' => 'decimal:2',
            'quantity_received' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'tax_rate_snapshot' => 'decimal:4',
            'line_subtotal' => 'decimal:2',
            'line_tax' => 'decimal:2',
            'line_total' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ProcurementOrder::class, 'purchase_order_id');
    }

    public function requisitionItem(): BelongsTo
    {
        return $this->belongsTo(ProcurementRequisitionItem::class, 'requisition_item_id');
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(FinanceTaxRate::class, 'tax_rate_id')->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'account_id');
    }

    public function remainingQuantity(): float
    {
        return max(0.0, round((float) $this->quantity_ordered - (float) $this->quantity_received, 2));
    }
}
