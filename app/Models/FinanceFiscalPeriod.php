<?php

namespace App\Models;

use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Database\Factories\FinanceFiscalPeriodFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceFiscalPeriod extends Model
{
    use Audited;

    /** @use HasFactory<FinanceFiscalPeriodFactory> */
    use HasFactory;

    protected $fillable = [
        'fiscal_year_id',
        'name',
        'fiscal_year',
        'starts_on',
        'ends_on',
        'status',
        'closed_at',
        'closed_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'status' => FiscalPeriodStatus::class,
            'closed_at' => 'datetime',
        ];
    }

    public function fiscalYearRecord(): BelongsTo
    {
        return $this->belongsTo(FinanceFiscalYear::class, 'fiscal_year_id');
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

    public function coversDate(CarbonInterface $date): bool
    {
        return $date->betweenIncluded($this->starts_on, $this->ends_on);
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
