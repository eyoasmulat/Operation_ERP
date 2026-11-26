<?php

namespace App\Models;

use App\Enums\Procurement\RequisitionPriority;
use App\Enums\Procurement\RequisitionStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProcurementRequisition extends Model
{
    use Audited;
    use SoftDeletes;

    protected $fillable = [
        'requisition_number',
        'title',
        'requested_by_user_id',
        'organizational_unit_id',
        'cost_center_id',
        'project_id',
        'preferred_vendor_id',
        'needed_by_date',
        'priority',
        'currency',
        'estimated_total',
        'status',
        'justification',
        'submitted_at',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'needed_by_date' => 'date',
            'priority' => RequisitionPriority::class,
            'status' => RequisitionStatus::class,
            'estimated_total' => 'decimal:2',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class)->withTrashed();
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(FinanceCostCenter::class, 'cost_center_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function preferredVendor(): BelongsTo
    {
        return $this->belongsTo(FinanceVendor::class, 'preferred_vendor_id')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProcurementRequisitionItem::class, 'requisition_id')->orderBy('sort_order')->orderBy('id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(ProcurementOrder::class, 'requisition_id')->orderByDesc('id');
    }

    public function isDraft(): bool
    {
        return $this->status === RequisitionStatus::Draft;
    }

    public function isSubmitted(): bool
    {
        return $this->status === RequisitionStatus::Submitted;
    }

    public function isApproved(): bool
    {
        return $this->status === RequisitionStatus::Approved;
    }
}
