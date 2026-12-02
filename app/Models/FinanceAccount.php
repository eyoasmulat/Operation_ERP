<?php

namespace App\Models;

use App\Enums\Finance\AccountType;
use App\Models\Concerns\Audited;
use Database\Factories\FinanceAccountFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceAccount extends Model
{
    use Audited;

    /** @use HasFactory<FinanceAccountFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'type',
        'parent_id',
        'normal_balance',
        'currency',
        'is_system',
        'is_cash_account',
        'system_role',
        'is_active',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'is_system' => 'boolean',
            'is_cash_account' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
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

    /**
     * Cash and Bank GL accounts eligible for customer deposits, vendor/expense payments,
     * bank account linking, and cash flow reporting.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCashAndBank(Builder $query): Builder
    {
        return $query
            ->where('type', AccountType::Asset->value)
            ->where('is_cash_account', true);
    }

    public function isCashOrBank(): bool
    {
        return $this->type === AccountType::Asset && (bool) $this->is_cash_account;
    }
}
