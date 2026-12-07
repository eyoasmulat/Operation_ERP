<?php

namespace App\Enums;

enum MovementType: string
{
    case Receipt = 'receipt';
    case Issue = 'issue';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
    case Return = 'return';
    case Disposal = 'disposal';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Stock In',
            self::Issue => 'Issue',
            self::TransferOut => 'Transfer Out',
            self::TransferIn => 'Transfer In',
            self::AdjustmentIn => 'Adjustment In',
            self::AdjustmentOut => 'Adjustment Out',
            self::Return => 'Return',
            self::Disposal => 'Disposal',
        };
    }

    public function isInbound(): bool
    {
        return in_array($this, [self::Receipt, self::TransferIn, self::AdjustmentIn, self::Return], true);
    }
}
