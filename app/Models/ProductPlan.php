<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPlan extends Model
{
    /** @var list<string> */
    public const BILLING_CYCLES = ['one_time', 'monthly', 'quarterly', 'yearly'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'name',
        'code',
        'billing_cycle',
        'unit_price',
        'currency',
        'description',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
