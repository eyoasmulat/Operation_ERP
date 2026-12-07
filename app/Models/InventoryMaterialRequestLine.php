<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'request_id',
    'item_id',
    'quantity_requested',
    'quantity_reserved',
    'quantity_issued',
    'notes',
])]
class InventoryMaterialRequestLine extends Model
{
    use Audited, HasFactory;

    protected $table = 'inventory_material_request_lines';

    protected function casts(): array
    {
        return [
            'quantity_requested' => 'decimal:4',
            'quantity_reserved' => 'decimal:4',
            'quantity_issued' => 'decimal:4',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(InventoryMaterialRequest::class, 'request_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function getRemainingQuantityAttribute(): string
    {
        return bcsub((string) $this->quantity_requested, (string) $this->quantity_issued, 4);
    }

    public function isFullyIssued(): bool
    {
        return bccomp((string) $this->quantity_issued, (string) $this->quantity_requested, 4) >= 0;
    }
}
