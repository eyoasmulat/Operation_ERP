<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'name',
    'location',
    'manager_id',
    'description',
    'is_active',
    'allow_negative_stock',
    'organizational_unit_id',
])]
class InventoryWarehouse extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_warehouses';

    protected static function booted(): void
    {
        static::saving(function (self $warehouse): void {
            if ($warehouse->isDirty('code') && $warehouse->code !== null) {
                $warehouse->code = strtoupper(trim($warehouse->code));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'allow_negative_stock' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryItem::class, 'warehouse_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryStockMovement::class, 'warehouse_id');
    }
}
