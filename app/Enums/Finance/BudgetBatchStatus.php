<?php

namespace App\Enums\Finance;

enum BudgetBatchStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Posted => 'Posted (Locked)',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'muted',
            self::Posted => 'success',
        };
    }
}
