<?php

namespace App\Models;

use App\Enums\SerialStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'item_id',
    'serial_no',
    'batch_id',
    'warehouse_id',
    'status',
    'current_holder_type',
    'current_holder_id',
])]
class InventorySerial extends Model
{
    use Audited, HasFactory;

    protected $table = 'inventory_serials';

    protected function casts(): array
    {
        return [
            'status' => SerialStatus::class,
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'batch_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function currentHolder(): MorphTo
    {
        return $this->morphTo();
    }
}
