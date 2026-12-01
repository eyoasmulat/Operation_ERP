<?php

namespace App\Models;

use App\Enums\Procurement\PurchaseOrderStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProcurementOrder extends Model
{
    use Audited;
    use SoftDeletes;

    protected $fillable = [
        'po_number',
        'requisition_id',
        'vendor_id',
        'cost_center_id',
        'project_id',
        'order_date',
        'expected_delivery_date',
        'currency',
        'subtotal',
        'tax_total',
        'total',
        'status',
        'delivery_address',
        'terms',
        'notes',
        'issued_at',
        'issued_by',
        'cancelled_at',
        'cancel_reason',
        'finance_bill_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_delivery_date' => 'date',
            'status' => PurchaseOrderStatus::class,
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(ProcurementRequisition::class, 'requisition_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(FinanceVendor::class, 'vendor_id')->withTrashed();
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(FinanceCostCenter::class, 'cost_center_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function financeBill(): BelongsTo
    {
        return $this->belongsTo(FinanceBill::class, 'finance_bill_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProcurementOrderItem::class, 'purchase_order_id')->orderBy('sort_order')->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ProcurementReceipt::class, 'purchase_order_id')->orderByDesc('received_date')->orderByDesc('id');
    }

    public function isDraft(): bool
    {
        return $this->status === PurchaseOrderStatus::Draft;
    }

    public function isIssued(): bool
    {
        return $this->status === PurchaseOrderStatus::Issued;
    }

    public function isReceivable(): bool
    {
        return in_array($this->status, [
            PurchaseOrderStatus::Issued,
            PurchaseOrderStatus::PartiallyReceived,
        ], true);
    }

    public function isBillable(): bool
    {
        return $this->finance_bill_id === null && in_array($this->status, [
            PurchaseOrderStatus::PartiallyReceived,
            PurchaseOrderStatus::Received,
        ], true);
    }

    public function isCancelled(): bool
    {
        return $this->status === PurchaseOrderStatus::Cancelled;
    }
}
