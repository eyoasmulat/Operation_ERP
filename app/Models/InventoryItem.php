<?php

namespace App\Models;

use App\Enums\ItemStatus;
use App\Enums\TrackingType;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'sku',
    'part_number',
    'name',
    'description',
    'specifications',
    'image_path',
    'document_path',
    'document_name',
    'category_id',
    'item_type_id',
    'unit_id',
    'tracking_type',
    'barcode',
    'brand',
    'model_number',
    'manufacturer',
    'is_serialized',
    'is_consumable',
    'reorder_level',
    'min_stock',
    'max_stock',
    'standard_cost',
    'list_price',
    'status',
    'owner_unit_id',
    'custom_fields',
])]
class InventoryItem extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_items';

    protected $appends = ['image_url', 'document_url'];

    protected function casts(): array
    {
        return [
            'item_type_id' => 'integer',
            'tracking_type' => TrackingType::class,
            'status' => ItemStatus::class,
            'is_serialized' => 'boolean',
            'is_consumable' => 'boolean',
            'reorder_level' => 'decimal:4',
            'min_stock' => 'decimal:4',
            'max_stock' => 'decimal:4',
            'standard_cost' => 'decimal:4',
            'list_price' => 'decimal:4',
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

    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'category_id');
    }

    public function itemType(): BelongsTo
    {
        return $this->belongsTo(InventoryItemType::class, 'item_type_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(InventoryUnit::class, 'unit_id');
    }

    public function ownerUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'owner_unit_id');
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(InventoryStockLevel::class, 'item_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryStockMovement::class, 'item_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class, 'item_id');
    }

    public function serials(): HasMany
    {
        return $this->hasMany(InventorySerial::class, 'item_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(InventoryAsset::class, 'item_id');
    }
}
