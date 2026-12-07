<?php

namespace App\Enums;

enum RequestStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case PartiallyFulfilled = 'partially_fulfilled';
    case Fulfilled = 'fulfilled';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Submitted',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::PartiallyFulfilled => 'Partially Fulfilled',
            self::Fulfilled => 'Fulfilled',
            self::Closed => 'Closed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Draft => '',
            self::Submitted => 'blue',
            self::Approved => 'green',
            self::Rejected, self::Cancelled => 'red',
            self::PartiallyFulfilled => 'amber',
            self::Fulfilled => 'green',
            self::Closed => 'purple',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Draft, self::Submitted, self::Approved, self::PartiallyFulfilled], true);
    }

    public function canIssue(): bool
    {
        return in_array($this, [self::Approved, self::PartiallyFulfilled], true);
    }
}
