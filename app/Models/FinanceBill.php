<?php

namespace App\Models;

use App\Enums\Finance\BillStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceBill extends Model
{
    use Audited;
    use SoftDeletes;

    /** @var list<string> */
    public const BILLING_CYCLES = ['one_time', 'monthly', 'quarterly', 'yearly'];

    protected $fillable = [
        'bill_number',
        'vendor_reference',
        'vendor_id',
        'parent_bill_id',
        'billing_period_key',
        'project_id',
        'cost_center_id',
        'bill_date',
        'due_date',
        'next_bill_date',
        'recurring_ends_on',
        'recurring_active',
        'status',
        'billing_cycle',
        'currency',
        'subtotal',
        'tax_total',
        'total',
        'amount_paid',
        'balance_due',
        'notes',
        'posted_at',
        'voided_at',
        'void_reason',
        'journal_entry_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'bill_date' => 'date',
            'due_date' => 'date',
            'next_bill_date' => 'date',
            'recurring_ends_on' => 'date',
            'recurring_active' => 'boolean',
            'status' => BillStatus::class,
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function isRecurring(): bool
    {
        return in_array($this->billing_cycle, ['monthly', 'quarterly', 'yearly'], true);
    }

    public function parentBill(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_bill_id');
    }

    public function generatedBills(): HasMany
    {
        return $this->hasMany(self::class, 'parent_bill_id')->orderByDesc('bill_date');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(FinanceVendor::class, 'vendor_id')->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(FinanceCostCenter::class, 'cost_center_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FinanceBillItem::class, 'bill_id')->orderBy('sort_order')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FinanceBillPayment::class, 'bill_id')->orderByDesc('payment_date')->orderByDesc('id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(FinanceJournalEntry::class, 'journal_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === BillStatus::Draft;
    }

    public function isVoid(): bool
    {
        return $this->status === BillStatus::Void;
    }

    public function isPaid(): bool
    {
        return $this->status === BillStatus::Paid;
    }

    public function effectiveStatus(): BillStatus
    {
        if (in_array($this->status, [BillStatus::Posted, BillStatus::PartiallyPaid], true)
            && (float) $this->balance_due > 0
            && $this->due_date !== null
            && $this->due_date->isBefore(now()->startOfDay())) {
            return BillStatus::Overdue;
        }

        return $this->status;
    }
}
