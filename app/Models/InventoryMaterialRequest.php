<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'request_no',
    'requester_id',
    'department_id',
    'warehouse_id',
    'required_date',
    'purpose',
    'status',
    'approved_by',
    'approved_at',
    'reject_reason',
    'closed_at',
    'notes',
])]
class InventoryMaterialRequest extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_material_requests';

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'required_date' => 'date',
            'approved_at' => 'datetime',
            'closed_at' => 'datetime',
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

    public function isDraft(): bool
    {
        return $this->status === RequestStatus::Draft;
    }

    public function isSubmitted(): bool
    {
        return $this->status === RequestStatus::Submitted;
    }

    public function isApproved(): bool
    {
        return $this->status === RequestStatus::Approved;
    }

    public function isFulfilled(): bool
    {
        return $this->status === RequestStatus::Fulfilled;
    }

    public function canBeIssued(): bool
    {
        return $this->status->canIssue();
    }
}
