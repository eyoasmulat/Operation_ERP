<?php

namespace App\Enums;

enum LeadStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Qualified = 'qualified';
    case Unqualified = 'unqualified';
    case Converted = 'converted';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::New => [self::Contacted, self::Qualified, self::Unqualified],
            self::Contacted => [self::Qualified, self::Unqualified, self::New],
            self::Qualified => [self::Contacted, self::Unqualified],
            self::Unqualified => [self::New, self::Contacted],
            self::Converted => [],
        };
    }
}
