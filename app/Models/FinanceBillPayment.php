<?php

namespace App\Models;

use App\Enums\Finance\PaymentMethod;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceBillPayment extends Model
{
    use Audited;

    protected $fillable = [
        'payment_number',
        'bill_id',
        'vendor_id',
        'payment_date',
        'amount',
        'withholding_amount',
        'currency',
        'payment_method',
        'reference',
        'withholding_reference',
        'notes',
        'payment_account_id',
        'journal_entry_id',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:2',
            'withholding_amount' => 'decimal:2',
            'payment_method' => PaymentMethod::class,
        ];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(FinanceBill::class, 'bill_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(FinanceVendor::class, 'vendor_id')->withTrashed();
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'payment_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(FinanceJournalEntry::class, 'journal_entry_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
