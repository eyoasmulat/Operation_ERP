<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'reservation_no',
    'item_id',
    'warehouse_id',
    'quantity',
    'demand_reference',
    'notes',
    'status',
    'reserved_by',
    'reserved_at',
    'released_by',
    'released_at',
])]
class InventoryReservation extends Model
{
    protected $table = 'inventory_reservations';

    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'warehouse_id' => 'integer',
            'quantity' => 'decimal:4',
            'reserved_by' => 'integer',
            'reserved_at' => 'datetime',
            'released_by' => 'integer',
            'released_at' => 'datetime',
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

    public function reserver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
