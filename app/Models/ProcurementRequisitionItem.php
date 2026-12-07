<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementRequisitionItem extends Model
{
    protected $fillable = [
        'requisition_id',
        'inventory_item_id',
        'description',
        'quantity',
        'unit_of_measure',
        'estimated_unit_price',
        'estimated_line_total',
        'expense_account_id',
        'notes',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'inventory_item_id' => 'integer',
            'quantity' => 'decimal:2',
            'estimated_unit_price' => 'decimal:2',
            'estimated_line_total' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(ProcurementRequisition::class, 'requisition_id');
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'expense_account_id');
    }
}
