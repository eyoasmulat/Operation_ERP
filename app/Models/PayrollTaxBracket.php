<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollTaxBracket extends Model
{
    use Audited;

    protected $fillable = [
        'tax_schedule_id',
        'minimum_income',
        'maximum_income',
        'tax_rate',
        'deductible_amount',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'minimum_income' => 'decimal:2',
            'maximum_income' => 'decimal:2',
            'tax_rate' => 'decimal:4',
            'deductible_amount' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    public function taxSchedule(): BelongsTo
    {
        return $this->belongsTo(
            PayrollTaxSchedule::class,
            'tax_schedule_id'
        );
    }
}
