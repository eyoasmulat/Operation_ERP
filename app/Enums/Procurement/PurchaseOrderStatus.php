<?php

namespace App\Enums\Procurement;

enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Billed = 'billed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Issued => 'Issued',
            self::PartiallyReceived => 'Partially Received',
            self::Received => 'Received',
            self::Billed => 'Billed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'slate',
            self::Issued => 'blue',
            self::PartiallyReceived => 'amber',
            self::Received => 'green',
            self::Billed => 'green',
            self::Cancelled => 'red',
        };
    }
}
