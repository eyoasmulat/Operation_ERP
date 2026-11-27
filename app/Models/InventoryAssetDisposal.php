<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'disposal_no',
    'asset_id',
    'reason',
    'disposed_at',
    'condition',
    'approved_by',
    'method',
    'disposal_value',
    'recipient',
    'document_path',
    'notes',
])]
class InventoryAssetDisposal extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_asset_disposals';

    protected function casts(): array
    {
        return [
            'disposed_at' => 'datetime',
            'disposal_value' => 'decimal:4',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(InventoryAsset::class, 'asset_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
