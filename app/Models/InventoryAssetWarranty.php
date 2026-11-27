<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'asset_id',
    'provider',
    'start_date',
    'end_date',
    'reference_no',
    'coverage_type',
    'status',
    'document_path',
    'terms',
    'notes',
])]
class InventoryAssetWarranty extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_asset_warranties';

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(InventoryAsset::class, 'asset_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->end_date >= now();
    }

    public function isExpired(): bool
    {
        return $this->end_date < now();
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        return $this->end_date >= now() && $this->end_date <= now()->addDays($days);
    }
}
