<?php

namespace App\Models;

use App\Enums\Finance\InvoiceStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceInvoice extends Model
{
    use Audited;
    use SoftDeletes;

    protected $fillable = [
        'invoice_number',
        'customer_id',
        'opportunity_id',
        'contracted_service_id',
        'billing_period_key',
        'project_id',
        'cost_center_id',
        'issue_date',
        'due_date',
        'status',
        'currency',
        'subtotal',
        'tax_total',
        'total',
        'amount_paid',
        'credited_total',
        'balance_due',
        'notes',
        'terms',
        'sent_at',
        'voided_at',
        'void_reason',
        'journal_entry_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'status' => InvoiceStatus::class,
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'credited_total' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'sent_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function contractedService(): BelongsTo
    {
        return $this->belongsTo(ContractedService::class, 'contracted_service_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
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
        return $this->hasMany(FinanceInvoiceItem::class, 'invoice_id')->orderBy('sort_order')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FinancePayment::class, 'invoice_id')->orderByDesc('payment_date')->orderByDesc('id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(FinanceCreditNote::class, 'invoice_id')->orderByDesc('issue_date')->orderByDesc('id');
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
        return $this->status === InvoiceStatus::Draft;
    }

    public function isVoid(): bool
    {
        return $this->status === InvoiceStatus::Void;
    }

    public function isPaid(): bool
    {
        return $this->status === InvoiceStatus::Paid;
    }

    public function effectiveStatus(): InvoiceStatus
    {
        if (
            in_array($this->status, [InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid], true)
            && $this->due_date !== null
            && $this->due_date->isBefore(today())
            && (float) $this->balance_due > 0
        ) {
            return InvoiceStatus::Overdue;
        }

        return $this->status;
    }
}
