<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollCalculationBase extends Model
{
    use Audited;

    protected $fillable = [
        'name',
        'code',
        'description',
        'definition',
        'is_taxable',
        'is_pensionable',
        'is_active',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'is_taxable' => 'boolean',
            'is_pensionable' => 'boolean',
            'is_active' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function salaryComponents(): HasMany
    {
        return $this->hasMany(
            SalaryComponent::class,
            'calculation_base_id'
        );
    }
}
