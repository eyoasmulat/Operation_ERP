<?php

namespace App\Models;

use App\Enums\MovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Immutable ledger entry for every inventory stock change.
 *
 * Rows are strictly append-only: the model refuses updates and deletes so the
 * ledger can only grow. Quantities are signed (inbound positive, outbound
 * negative).
 */
#[Fillable([
    'movement_no',
    'item_id',
    'serial_id',
    'warehouse_id',
    'type',
    'reason',
    'quantity',
    'balance_after',
    'reference',
    'notes',
    'performed_by',
    'moved_at',
])]
class InventoryStockMovement extends Model
{
    use HasFactory;

    protected $table = 'inventory_stock_movements';

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new RuntimeException('Stock movements are immutable and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new RuntimeException('Stock movements are immutable and cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'quantity' => 'decimal:4',
            'balance_after' => 'decimal:4',
            'moved_at' => 'datetime',
            'created_at' => 'datetime',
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

    public function serial(): BelongsTo
    {
        return $this->belongsTo(InventorySerial::class, 'serial_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
