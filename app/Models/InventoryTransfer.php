<?php

namespace App\Models;

use App\Enums\TransferStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'transfer_no',
    'from_warehouse_id',
    'to_warehouse_id',
    'item_id',
    'destination_item_id',
    'quantity',
    'quantity_received',
    'status',
    'transfer_date',
    'dispatched_by',
    'dispatched_at',
    'received_by',
    'received_at',
    'notes',
])]
class InventoryTransfer extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_transfers';

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'quantity_received' => 'decimal:4',
            'status' => TransferStatus::class,
            'transfer_date' => 'date',
            'dispatched_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'to_warehouse_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function destinationItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'destination_item_id');
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isDraft(): bool
    {
        return $this->status === TransferStatus::Draft;
    }

    public function isInTransit(): bool
    {
        return $this->status === TransferStatus::InTransit;
    }

    public function isReceived(): bool
    {
        return $this->status === TransferStatus::Received;
    }
}
