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
    'request_no',
    'requester_id',
    'warehouse_id',
    'project_id',
    'ticket_id',
    'department_id',
    'status',
    'approved_by',
    'approved_at',
    'reject_reason',
    'notes',
])]
class InventoryMaterialRequest extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_material_requests';

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'department_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryMaterialRequestLine::class, 'request_id');
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(InventoryStockMovement::class, 'reference');
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::Draft;
    }

    public function isSubmitted(): bool
    {
        return $this->status === DocumentStatus::Submitted;
    }

    public function isApproved(): bool
    {
        return $this->status === DocumentStatus::Approved;
    }

    public function isFullyIssued(): bool
    {
        return $this->status === DocumentStatus::Issued;
    }
}
