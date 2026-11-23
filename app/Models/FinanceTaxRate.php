<?php

namespace App\Models;

use App\Enums\Finance\TaxType;
use App\Models\Concerns\Audited;
use Database\Factories\FinanceTaxRateFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceTaxRate extends Model
{
    use Audited;

    /** @use HasFactory<FinanceTaxRateFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'rate',
        'type',
        'is_inclusive',
        'tax_account_id',
        'is_default',
        'is_active',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'type' => TaxType::class,
            'is_inclusive' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function taxAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'tax_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
