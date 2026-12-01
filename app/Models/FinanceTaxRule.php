<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceTaxRule extends Model
{
    use Audited;

    public const CATEGORY_VAT = 'vat';

    public const CATEGORY_WHT_GOODS = 'wht_goods';

    public const CATEGORY_WHT_SERVICES = 'wht_services';

    public const CATEGORY_WHT_NO_TIN = 'wht_no_tin';

    public const CATEGORY_CIT = 'cit';

    public const CATEGORY_MAT = 'mat';

    public const CATEGORY_CIT_QUARTERLY_ADVANCE = 'cit_quarterly_advance';

    public const CATEGORY_OTHER = 'other';

    protected $fillable = [
        'code',
        'name',
        'tax_category',
        'calculation_basis',
        'rate',
        'threshold_amount',
        'effective_from',
        'effective_to',
        'gl_account_id',
        'proclamation_ref',
        'is_active',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'threshold_amount' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'gl_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeEffectiveOn(Builder $query, string $date): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $date)
            ->where(function (Builder $q) use ($date): void {
                $q->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $date);
            });
    }

    /**
     * @return array<string, string>
     */
    public static function categories(): array
    {
        return [
            self::CATEGORY_VAT => 'VAT (Value Added Tax)',
            self::CATEGORY_WHT_GOODS => 'WHT — Supply of Goods',
            self::CATEGORY_WHT_SERVICES => 'WHT — Provision of Services',
            self::CATEGORY_WHT_NO_TIN => 'WHT — No Valid TIN / License',
            self::CATEGORY_CIT => 'Corporate Income Tax (CIT)',
            self::CATEGORY_MAT => 'Minimum Alternative Tax (MAT)',
            self::CATEGORY_CIT_QUARTERLY_ADVANCE => 'Quarterly Advance CIT (% of Prior Year)',
            self::CATEGORY_OTHER => 'Other Statutory Tax',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function calculationBases(): array
    {
        return [
            'transaction_subtotal' => 'Transaction Subtotal',
            'vat_net' => 'Output VAT minus Input VAT',
            'net_profit' => 'Posted Net Profit (Revenue − Expenses)',
            'gross_turnover' => 'Posted Gross Turnover (Revenue)',
            'prior_year_tax' => 'Prior Fiscal Year Final CIT/MAT Liability',
        ];
    }
}
