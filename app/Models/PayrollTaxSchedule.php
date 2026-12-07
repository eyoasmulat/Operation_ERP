<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollTaxSchedule extends Model
{
    use Audited;

    protected $fillable = [
        'name',
        'code',
        'country_code',
        'currency_code',
        'effective_from',
        'effective_to',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function brackets(): HasMany
    {
        return $this->hasMany(
            PayrollTaxBracket::class,
            'tax_schedule_id'
        )->orderBy('sort_order');
    }
}
