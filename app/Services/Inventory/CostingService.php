<?php

namespace App\Services\Inventory;

/**
 * Calculates moving weighted average cost and stock valuation using BCMath.
 */
class CostingService
{
    public const PRECISION = 4;

    public function calculateNewAverageCost(
        string|float $existingQty,
        string|float $existingAvgCost,
        string|float $receivedQty,
        string|float $receivedUnitCost
    ): string {
        $eQty = (string) max(0, (float) $existingQty);
        $eCost = (string) max(0, (float) $existingAvgCost);
        $rQty = (string) max(0, (float) $receivedQty);
        $rCost = (string) max(0, (float) $receivedUnitCost);

        $totalQty = bcadd($eQty, $rQty, self::PRECISION);

        if (bccomp($totalQty, '0', self::PRECISION) <= 0) {
            return '0.0000';
        }

        $existingValue = bcmul($eQty, $eCost, self::PRECISION + 2);
        $receivedValue = bcmul($rQty, $rCost, self::PRECISION + 2);
        $combinedValue = bcadd($existingValue, $receivedValue, self::PRECISION + 2);

        return bcdiv($combinedValue, $totalQty, self::PRECISION);
    }

    public function calculateValuation(string|float $quantity, string|float $unitCost): string
    {
        $qty = (string) max(0, (float) $quantity);
        $cost = (string) max(0, (float) $unitCost);

        return bcmul($qty, $cost, self::PRECISION);
    }
}
