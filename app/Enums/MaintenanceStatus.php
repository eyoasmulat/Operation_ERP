<?php

namespace App\Enums;

enum MaintenanceStatus: string
{
    case Reported = 'reported';
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Reported => 'Reported',
            self::Pending => 'Pending',
            self::InProgress => 'In Progress',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Reported => 'blue',
            self::Pending => 'amber',
            self::InProgress => 'amber',
            self::Completed => 'green',
            self::Cancelled => 'red',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Reported, self::Pending, self::InProgress], true);
    }
}
