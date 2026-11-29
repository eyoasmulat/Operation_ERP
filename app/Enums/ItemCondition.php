<?php

namespace App\Enums;

enum ItemCondition: string
{
    case New = 'new';
    case Good = 'good';
    case Fair = 'fair';
    case Poor = 'poor';
    case Damaged = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Good => 'Good',
            self::Fair => 'Fair',
            self::Poor => 'Poor',
            self::Damaged => 'Damaged',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::New, self::Good => 'green',
            self::Fair => 'amber',
            self::Poor, self::Damaged => 'red',
        };
    }
}
