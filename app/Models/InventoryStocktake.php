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

#[Fillable([
    'count_no',
    'warehouse_id',
    'scope',
    'status',
    'created_by',
    'approved_by',
    'approved_at',
    'counted_at',
    'notes',
])]
class InventoryStocktake extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_stocktakes';

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'approved_at' => 'datetime',
            'counted_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryStocktakeLine::class, 'stocktake_id');
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(InventoryStockMovement::class, 'reference');
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::Draft;
    }

    public function isInProgress(): bool
    {
        return $this->status === DocumentStatus::InProgress;
    }

    public function isCompleted(): bool
    {
        return $this->status === DocumentStatus::Completed;
    }

    public function isApproved(): bool
    {
        return $this->status === DocumentStatus::Approved;
    }
}
