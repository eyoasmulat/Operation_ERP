<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceVendor extends Model
{
    use Audited;
    use SoftDeletes;

    protected $fillable = [
        'vendor_number',
        'name',
        'tax_id',
        'email',
        'phone',
        'address',
        'default_expense_account_id',
        'payment_terms_days',
        'currency',
        'is_active',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_terms_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function defaultExpenseAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'default_expense_account_id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(FinanceBill::class, 'vendor_id');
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
