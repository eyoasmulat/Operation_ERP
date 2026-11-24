<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Goods Receipt Note (GRN) Header
 */
#[Fillable([
    'receipt_no',
    'warehouse_id',
    'supplier_ref',
    'received_at',
    'status',
    'received_by',
    'posted_by',
    'posted_at',
    'notes',
])]
class InventoryGoodsReceipt extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_goods_receipts';

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'received_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryGoodsReceiptLine::class, 'receipt_id');
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(InventoryStockMovement::class, 'reference');
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === DocumentStatus::Posted;
    }

    public function getTotalValueAttribute(): string
    {
        $total = '0.0000';
        foreach ($this->lines as $line) {
            $total = bcadd($total, $line->subtotal, 4);
        }
        return $total;
    }
}
