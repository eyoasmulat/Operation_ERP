<?php

namespace App\Models;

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
        'tax_type_id',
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
            'is_inclusive' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function taxType(): BelongsTo
    {
        return $this->belongsTo(FinanceTaxType::class, 'tax_type_id')->withTrashed();
    }

    public function typeLabel(): string
    {
        return $this->taxType?->name ?? ($this->type ?: '—');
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
