<?php

namespace App\Enums\Finance;

enum TaxType: string
{
    case Vat = 'vat';
    case Withholding = 'withholding';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Vat => 'VAT',
            self::Withholding => 'Withholding Tax',
            self::Other => 'Other Tax',
        };
    }
}
