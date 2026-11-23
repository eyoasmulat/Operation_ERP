<?php

namespace App\Enums\Finance;

enum ExpenseCategory: string
{
    case Travel = 'travel';
    case Meals = 'meals';
    case Supplies = 'supplies';
    case Software = 'software';
    case Utilities = 'utilities';
    case Equipment = 'equipment';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Travel => 'Travel & Transport',
            self::Meals => 'Meals & Per Diem',
            self::Supplies => 'Office Supplies',
            self::Software => 'Software & Subscriptions',
            self::Utilities => 'Utilities & Internet',
            self::Equipment => 'Equipment & Hardware',
            self::Other => 'Other',
        };
    }
}
