<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollPensionSetting extends Model
{
    use Audited;

    protected $fillable = [
        'name',
        'code',
        'country_code',
        'currency_code',
        'employee_contribution_rate',
        'employer_contribution_rate',
        'calculation_base_id',
        'effective_from',
        'effective_to',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'employee_contribution_rate' => 'decimal:4',
            'employer_contribution_rate' => 'decimal:4',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function calculationBase(): BelongsTo
    {
        return $this->belongsTo(
            PayrollCalculationBase::class,
            'calculation_base_id'
        );
    }
}
