<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class LeadProduct extends Pivot
{
    /**
     * Pivot table name (singular, explicitly declared).
     */
    protected $table = 'lead_product';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'lead_id',
        'product_id',
        'product_plan_id',
        'plan_name',
        'description',
        'quantity',
        'unit_price',
        'discount_amount',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(ProductPlan::class, 'product_plan_id');
    }

    /**
     * Line total for this row, mirroring opportunity line-item math.
     */
    public function lineTotal(): float
    {
        return round(max(0, ((float) $this->quantity * (float) $this->unit_price) - (float) $this->discount_amount), 2);
    }

    /**
     * Replace a lead's product lines from validated `line_items` input.
     *
     * Each entry carries product_id, optional product_plan_id/description,
     * quantity, unit_price and discount_amount — the same shape the
     * opportunity quotation table submits.
     *
     * @param  array<int, array<string, mixed>>  $lineItems
     */
    public static function syncForLead(Lead $lead, array $lineItems): void
    {
        $rows = [];
        $planNames = [];

        foreach (array_values($lineItems) as $index => $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            if ($productId <= 0) {
                continue;
            }

            $planId = ! empty($item['product_plan_id']) ? (int) $item['product_plan_id'] : null;

            if ($planId !== null && ! isset($planNames[$planId])) {
                $planNames[$planId] = ProductPlan::query()->whereKey($planId)->value('name');
            }

            $rows[] = [
                'product_id' => $productId,
                'product_plan_id' => $planId,
                'plan_name' => $planId !== null ? ($planNames[$planId] ?? null) : null,
                'description' => $item['description'] ?? null,
                'quantity' => isset($item['quantity']) && is_numeric($item['quantity']) && (float) $item['quantity'] > 0
                    ? (float) $item['quantity']
                    : 1.0,
                'unit_price' => isset($item['unit_price']) && is_numeric($item['unit_price']) && (float) $item['unit_price'] >= 0
                    ? (float) $item['unit_price']
                    : 0.0,
                'discount_amount' => isset($item['discount_amount']) && is_numeric($item['discount_amount']) && (float) $item['discount_amount'] >= 0
                    ? (float) $item['discount_amount']
                    : 0.0,
                'sort_order' => $index,
            ];
        }

        $lead->products()->detach();

        foreach ($rows as $row) {
            $lead->products()->attach($row['product_id'], array_diff_key($row, ['product_id' => true]));
        }
    }
}
