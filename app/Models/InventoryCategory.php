<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'code', 'track_individually', 'description', 'is_active'])]
class InventoryCategory extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_categories';

    protected static function booted(): void
    {
        static::saving(function (self $category): void {
            if ($category->isDirty('code') && $category->code !== null) {
                $category->code = strtoupper(trim($category->code));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'track_individually' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryItem::class, 'category_id');
    }

    public function isIndividuallyTracked(): bool
    {
        return $this->track_individually;
    }
}
