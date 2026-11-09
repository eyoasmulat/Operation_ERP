<?php

namespace App\Services\Crm;

use App\Models\Opportunity;
use App\Models\OpportunityLineItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Handles quoting and line items on Opportunities:
 * - Freezes product name, SKU, and unit price into historical snapshots at quote time.
 * - Enforces that opportunities.estimated_amount is independent and never automatically overwritten.
 */
class OpportunityQuotingService
{
    /**
     * Replaces or synchronizes the quoted line items for an Opportunity.
     *
     * @param  list<array{
     *     product_id?: ?int,
     *     product_name?: ?string,
     *     product_sku?: ?string,
     *     description?: ?string,
     *     quantity?: float|int|string,
     *     unit_price?: float|int|string,
     *     discount_amount?: float|int|string,
     * }>  $items
     * @return list<OpportunityLineItem>
     */
    public function syncLineItems(Opportunity $opportunity, array $items): array
    {
        return DB::transaction(function () use ($opportunity, $items): array {
            // Preserve the original opportunity amount
            $originalAmount = $opportunity->estimated_amount;

            $opportunity->lineItems()->delete();

            $createdItems = [];
            $currency = $opportunity->currency ?? 'USD';

            foreach (array_values($items) as $index => $item) {
                $productId = ! empty($item['product_id']) ? (int) $item['product_id'] : null;
                $product = $productId ? Product::query()->find($productId) : null;

                // Freeze product snapshot: name, sku, unit price
                $productName = $item['product_name'] ?? $product?->name;
                $productSku = $item['product_sku'] ?? $product?->sku;
                $description = $item['description'] ?? $productName ?? 'Quote item';

                $unitPrice = isset($item['unit_price']) && is_numeric($item['unit_price'])
                    ? (float) $item['unit_price']
                    : (float) ($product?->unit_price ?? 0);

                $quantity = isset($item['quantity']) && is_numeric($item['quantity'])
                    ? (float) $item['quantity']
                    : 1.0;

                if ($quantity <= 0) {
                    $quantity = 1.0;
                }

                $discountAmount = isset($item['discount_amount']) && is_numeric($item['discount_amount'])
                    ? (float) $item['discount_amount']
                    : 0.0;

                $lineTotal = round(max(0, ($quantity * $unitPrice) - $discountAmount), 4);

                $lineItem = OpportunityLineItem::query()->create([
                    'opportunity_id' => $opportunity->id,
                    'product_id' => $productId,
                    'product_name' => $productName,
                    'product_sku' => $productSku,
                    'description' => $description,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount_amount' => $discountAmount,
                    'line_total' => $lineTotal,
                    'currency' => $currency,
                    'currency_code' => $currency,
                    'sort_order' => $index,
                ]);

                $createdItems[] = $lineItem;
            }

            // Explicitly assert and ensure that opportunity amount was never altered
            $opportunity->refresh();
            if ((string) $opportunity->estimated_amount !== (string) $originalAmount) {
                $opportunity->forceFill(['estimated_amount' => $originalAmount])->saveQuietly();
            }

            return $createdItems;
        });
    }

    /**
     * Calculates the quote summary without altering the Opportunity amount.
     *
     * @return array{
     *     subtotal: float,
     *     total_discount: float,
     *     grand_total: float,
     *     items_count: int,
     *     currency: string
     * }
     */
    public function calculateQuoteTotals(Opportunity $opportunity): array
    {
        $items = $opportunity->lineItems;
        $subtotal = 0.0;
        $totalDiscount = 0.0;

        foreach ($items as $item) {
            $subtotal += ((float) $item->quantity * (float) $item->unit_price);
            $totalDiscount += (float) $item->discount_amount;
        }

        $grandTotal = round(max(0, $subtotal - $totalDiscount), 2);

        return [
            'subtotal' => round($subtotal, 2),
            'total_discount' => round($totalDiscount, 2),
            'grand_total' => $grandTotal,
            'items_count' => $items->count(),
            'currency' => $opportunity->currency ?? 'USD',
        ];
    }
}

