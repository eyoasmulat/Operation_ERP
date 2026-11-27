<?php

namespace App\Models;

use App\Enums\MaintenanceStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'maintenance_no',
    'asset_id',
    'type',
    'problem_description',
    'reported_at',
    'reported_by',
    'technician_id',
    'external_provider',
    'cost',
    'status',
    'started_at',
    'completed_at',
    'work_performed',
    'notes',
])]
class InventoryAssetMaintenance extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_asset_maintenance';

    protected function casts(): array
    {
        return [
            'status' => MaintenanceStatus::class,
            'reported_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cost' => 'decimal:4',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(InventoryAsset::class, 'asset_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function isInProgress(): bool
    {
        return $this->status === MaintenanceStatus::InProgress;
    }

    public function isCompleted(): bool
    {
        return $this->status === MaintenanceStatus::Completed;
    }
}
