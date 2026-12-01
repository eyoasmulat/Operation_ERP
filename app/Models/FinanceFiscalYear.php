<?php

namespace App\Models;

use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceFiscalYear extends Model
{
    use Audited;

    protected $fillable = [
        'name',
        'starts_on',
        'ends_on',
        'status',
        'legacy_gross_turnover',
        'legacy_final_tax_amount',
        'closed_at',
        'closed_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'status' => FiscalPeriodStatus::class,
            'legacy_gross_turnover' => 'decimal:2',
            'legacy_final_tax_amount' => 'decimal:2',
            'closed_at' => 'datetime',
        ];
    }

    public function periods(): HasMany
    {
        return $this->hasMany(FinanceFiscalPeriod::class, 'fiscal_year_id')->orderBy('starts_on');
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(FinanceCostCenterBudget::class, 'fiscal_year_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isClosed(): bool
    {
        return $this->status === FiscalPeriodStatus::Closed;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', FiscalPeriodStatus::Open->value);
    }
}
