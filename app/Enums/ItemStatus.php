<?php

namespace App\Enums;

/**
 * Lifecycle of an individually managed inventory item.
 *
 * Quantity-based items always stay at {@see ItemStatus::Available}; their
 * availability is expressed by {@see StockStatus} instead.
 */
enum ItemStatus: string
{
    case Available = 'available';
    case Received = 'received';
    case Assigned = 'assigned';
    case Returned = 'returned';
    case UnderMaintenance = 'under_maintenance';
    case Damaged = 'damaged';
    case Lost = 'lost';
    case Retired = 'retired';
    case Disposed = 'disposed';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::Received => 'Awaiting Stock In',
            self::Assigned => 'Assigned',
            self::Returned => 'Returned',
            self::UnderMaintenance => 'Under Maintenance',
            self::Damaged => 'Damaged',
            self::Lost => 'Lost',
            self::Retired => 'Retired',
            self::Disposed => 'Disposed',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Available => 'green',
            self::Received => 'amber',
            self::Assigned => 'blue',
            self::UnderMaintenance => 'amber',
            self::Damaged => 'red',
            self::Retired => 'purple',
            self::Returned, self::Lost, self::Disposed => '',
        };
    }

    /** @return list<self> */
    public static function assignable(): array
    {
        return [self::Available];
    }

    public function isFinal(): bool
    {
        return $this === self::Disposed;
    }
}
