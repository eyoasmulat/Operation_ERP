<?php

namespace App\Enums;

/**
 * Calculated availability of quantity-based stock.
 *
 * Derived from the item quantity against its reorder level; it is never
 * persisted as an independent source of truth.
 */
enum StockStatus: string
{
    case InStock = 'in_stock';
    case LowStock = 'low_stock';
    case OutOfStock = 'out_of_stock';

    public function label(): string
    {
        return match ($this) {
            self::InStock => 'In Stock',
            self::LowStock => 'Low Stock',
            self::OutOfStock => 'Out of Stock',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::InStock => 'green',
            self::LowStock => 'amber',
            self::OutOfStock => 'red',
        };
    }
}
