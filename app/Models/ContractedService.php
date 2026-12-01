<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractedService extends Model
{
    /** @var list<string> */
    public const BILLING_CYCLES = ['one_time', 'monthly', 'quarterly', 'yearly'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'customer_id',
        'product_id',
        'product_plan_id',
        'plan_name',
        'status',
        'billing_cycle',
        'contract_reference',
        'unit_price',
        'quantity',
        'currency_code',
        'starts_on',
        'ends_on',
        'next_billing_date',
        'last_billed_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:4',
            'quantity' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'next_billing_date' => 'date',
            'last_billed_at' => 'datetime',
        ];
    }

    public function isRecurring(): bool
    {
        return in_array($this->billing_cycle, ['monthly', 'quarterly', 'yearly'], true);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<ProductPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(ProductPlan::class, 'product_plan_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
