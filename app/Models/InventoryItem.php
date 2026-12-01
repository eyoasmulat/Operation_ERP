<?php

namespace App\Models;

use App\Enums\ItemCondition;
use App\Enums\ItemStatus;
use App\Enums\StockStatus;
use App\Models\Concerns\Audited;
use App\Services\Inventory\ItemCodeGenerator;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The single inventory entity.
 *
 * A row represents the stock of one product in one warehouse. Individually
 * managed categories create one row per physical unit (quantity = 1); all rows
 * of the same product share a {@see $product_key} so transfers can find or
 * create the destination row.
 */
#[Fillable([
    'code',
    'product_key',
    'name',
    'description',
    'brand',
    'category_id',
    'material_type_id',
    'warehouse_id',
    'unit',
    'quantity',
    'reserved_quantity',
    'reorder_level',
    'max_stock_level',
    'expiry_date',
    'condition',
    'item_status',
    'image_path',
    'document_path',
    'document_name',
    'created_by',
])]
class InventoryItem extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_items';

    protected static function booted(): void
    {
        static::creating(function (self $item): void {
            if (blank($item->product_key)) {
                $item->product_key = self::productKeyFor($item);
            }

            if (blank($item->code)) {
                $category = InventoryCategory::query()->findOrFail($item->category_id);
                $item->code = app(ItemCodeGenerator::class)->generate($category);
            }

            if (blank($item->created_by) && auth()->check()) {
                $item->created_by = auth()->id();
            }
        });
    }

    /**
     * Stable grouping key shared by every warehouse row of the same product.
     */
    public static function productKeyFor(self $item): string
    {
        $key = implode('|', [
            mb_strtolower(trim((string) $item->name)),
            (string) $item->category_id,
            mb_strtolower(trim((string) $item->brand)),
            mb_strtolower(trim((string) $item->unit)),
        ]);

        $hash = hash('sha256', $key);

        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-'.substr($hash, 12, 4).'-'
            .substr($hash, 16, 4).'-'.substr($hash, 20, 12);
    }

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'material_type_id' => 'integer',
            'warehouse_id' => 'integer',
            'quantity' => 'decimal:4',
            'reserved_quantity' => 'decimal:4',
            'reorder_level' => 'decimal:4',
            'max_stock_level' => 'decimal:4',
            'expiry_date' => 'date',
            'condition' => ItemCondition::class,
            'item_status' => ItemStatus::class,
            'created_by' => 'integer',
        ];
    }

    public function getAvailableQuantityAttribute(): string
    {
        return $this->availableQuantity();
    }

    public function getStockStatusAttribute(): StockStatus
    {
        return $this->stockStatus();
    }

    public function availableQuantity(): string
    {
        return bcsub((string) $this->quantity, (string) $this->reserved_quantity, 4);
    }

    public function stockStatus(): StockStatus
    {
        $quantity = (float) $this->quantity;
        $reorderLevel = (float) $this->reorder_level;

        if ($quantity <= 0) {
            return StockStatus::OutOfStock;
        }

        if ($reorderLevel > 0 && $quantity <= $reorderLevel) {
            return StockStatus::LowStock;
        }

        return StockStatus::InStock;
    }

    public function isIndividuallyTracked(): bool
    {
        return (bool) $this->category?->track_individually;
    }

    public function isQuantityBased(): bool
    {
        return ! $this->isIndividuallyTracked();
    }

    public function isAvailable(): bool
    {
        return $this->item_status === ItemStatus::Available;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'category_id');
    }

    public function materialType(): BelongsTo
    {
        return $this->belongsTo(InventoryMaterialType::class, 'material_type_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryStockMovement::class, 'item_id')->latest('moved_at');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(InventoryAssignment::class, 'item_id')->latest('assigned_at');
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(InventoryAssignment::class, 'item_id')->whereNull('returned_at');
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(InventoryMaintenance::class, 'item_id')->latest('reported_at');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(InventoryAdjustment::class, 'item_id')->latest('adjusted_at');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(InventoryReservation::class, 'item_id')->latest('reserved_at');
    }
}
