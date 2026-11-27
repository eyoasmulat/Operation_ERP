<?php

namespace App\Models;

use App\Enums\AssetCondition;
use App\Enums\AssetStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'asset_tag',
    'item_id',
    'serial_id',
    'brand',
    'model',
    'manufacturer',
    'purchase_date',
    'purchase_cost',
    'supplier_id',
    'condition',
    'status',
    'warehouse_id',
    'location_id',
    'image_path',
    'document_path',
    'document_name',
    'specifications',
    'notes',
    'custom_fields',
])]
class InventoryAsset extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_assets';

    protected $appends = ['image_url', 'document_url'];

    protected function casts(): array
    {
        return [
            'condition' => AssetCondition::class,
            'status' => AssetStatus::class,
            'purchase_date' => 'date',
            'purchase_cost' => 'decimal:4',
            'custom_fields' => 'array',
        ];
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? asset('storage/'.$this->image_path) : null;
    }

    public function getDocumentUrlAttribute(): ?string
    {
        return $this->document_path ? asset('storage/'.$this->document_path) : null;
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(InventorySerial::class, 'serial_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(InventoryAssetAssignment::class, 'asset_id');
    }

    public function currentAssignment()
    {
        return $this->hasOne(InventoryAssetAssignment::class, 'asset_id')
            ->whereNull('returned_at')
            ->latest('assigned_at');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(InventoryAssetStatusHistory::class, 'asset_id');
    }

    public function maintenance(): HasMany
    {
        return $this->hasMany(InventoryAssetMaintenance::class, 'asset_id');
    }

    public function warranties(): HasMany
    {
        return $this->hasMany(InventoryAssetWarranty::class, 'asset_id');
    }

    public function disposals(): HasMany
    {
        return $this->hasMany(InventoryAssetDisposal::class, 'asset_id');
    }

    // Status check methods
    public function isAvailable(): bool
    {
        return $this->status === AssetStatus::Available;
    }

    public function isAssigned(): bool
    {
        return $this->status === AssetStatus::Assigned;
    }

    public function canBeAssigned(): bool
    {
        return in_array($this->status, [
            AssetStatus::Available,
            AssetStatus::Received,
        ]);
    }
}
