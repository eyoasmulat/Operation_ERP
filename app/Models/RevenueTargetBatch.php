<?php

namespace App\Models;

use App\Enums\Finance\BudgetBatchStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RevenueTargetBatch extends Model
{
    use Audited;

    protected $fillable = [
        'target_number',
        'name',
        'fiscal_year_id',
        'duration_months',
        'starts_on',
        'ends_on',
        'currency',
        'total_target',
        'status',
        'notes',
        'posted_by',
        'posted_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'duration_months' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'total_target' => 'decimal:2',
            'status' => BudgetBatchStatus::class,
            'posted_at' => 'datetime',
        ];
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FinanceFiscalYear::class, 'fiscal_year_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RevenueTargetAllocation::class, 'target_batch_id')->orderBy('id');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === BudgetBatchStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === BudgetBatchStatus::Posted;
    }

    public function durationLabel(): string
    {
        if ($this->duration_months === null) {
            return 'Custom range';
        }

        return match ($this->duration_months) {
            1 => '1 Month (Monthly)',
            3 => '3 Months (Quarterly)',
            6 => '6 Months (Semi-Annual)',
            12 => '12 Months (Annual)',
            default => "{$this->duration_months} Months",
        };
    }
}
