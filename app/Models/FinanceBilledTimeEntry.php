<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceBilledTimeEntry extends Model
{
    protected $fillable = [
        'time_entry_id',
        'invoice_id',
        'invoice_item_id',
        'billed_hours',
        'hourly_rate',
        'billed_amount',
        'currency',
    ];

    protected function casts(): array
    {
        return [
            'billed_hours' => 'decimal:2',
            'hourly_rate' => 'decimal:2',
            'billed_amount' => 'decimal:2',
        ];
    }

    public function timeEntry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FinanceInvoice::class, 'invoice_id');
    }
}
