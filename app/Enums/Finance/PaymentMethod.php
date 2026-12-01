<?php

namespace App\Enums\Finance;

enum PaymentMethod: string
{
    case BankTransfer = 'bank_transfer';
    case Cash = 'cash';
    case Cheque = 'cheque';
    case MobileMoney = 'mobile_money';
    case Card = 'card';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::BankTransfer => 'Bank Transfer',
            self::Cash => 'Cash',
            self::Cheque => 'Cheque',
            self::MobileMoney => 'Mobile Money (Telebirr / CBE Birr)',
            self::Card => 'Card',
            self::Other => 'Other',
        };
    }
}
