<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryComponent extends Model
{
    use Audited;

    protected $fillable = [
        'component_name_id',
        'calculation_base_id',
        'name',
        'code',
        'type',
        'calculation_type',
        'default_amount',
        'default_percentage',
        'currency_code',
        'is_taxable',
        'is_pensionable',
        'is_active',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'default_amount' => 'decimal:2',
            'default_percentage' => 'decimal:4',
            'is_taxable' => 'boolean',
            'is_pensionable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Master component name and code.
     */
    public function componentName(): BelongsTo
    {
        return $this->belongsTo(ComponentName::class);
    }

    /**
     * Configured calculation base used by percentage components.
     */
    public function calculationBase(): BelongsTo
    {
        return $this->belongsTo(
            PayrollCalculationBase::class,
            'calculation_base_id'
        );
    }

    /**
     * Employee salary component assignments.
     */
    public function employeeSalaryComponents(): HasMany
    {
        return $this->hasMany(EmployeeSalaryComponent::class);
    }
}
