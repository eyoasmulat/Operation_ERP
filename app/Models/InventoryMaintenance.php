<?php

namespace App\Models;

use App\Enums\MaintenanceStatus;
use App\Enums\MaintenanceType;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'maintenance_no',
    'item_id',
    'type',
    'issue',
    'reported_at',
    'reported_by',
    'technician',
    'technician_email',
    'estimated_cost',
    'status',
    'started_at',
    'completed_at',
    'work_performed',
    'notes',
])]
class InventoryMaintenance extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_maintenance';

    protected function casts(): array
    {
        return [
            'type' => MaintenanceType::class,
            'status' => MaintenanceStatus::class,
            'reported_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'estimated_cost' => 'decimal:4',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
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
