<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceBankReconciliationLine extends Model
{
    protected $fillable = [
        'reconciliation_id',
        'journal_line_id',
        'cleared_amount',
    ];

    protected function casts(): array
    {
        return [
            'cleared_amount' => 'decimal:2',
        ];
    }

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(FinanceBankReconciliation::class, 'reconciliation_id');
    }

    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(FinanceJournalLine::class, 'journal_line_id');
    }
}
