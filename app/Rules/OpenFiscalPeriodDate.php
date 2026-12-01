<?php

namespace App\Rules;

use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceFiscalPeriod;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class OpenFiscalPeriodDate implements ValidationRule
{
    /**
     * Reject dates that fall inside a closed fiscal period.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return;
        }

        $closed = FinanceFiscalPeriod::query()
            ->where('status', FiscalPeriodStatus::Closed->value)
            ->whereDate('starts_on', '<=', $value)
            ->whereDate('ends_on', '>=', $value)
            ->first(['id', 'name']);

        if ($closed !== null) {
            $fail("Cannot use {$value}: fiscal period \"{$closed->name}\" is closed. Choose a date in an open period.");
        }
    }
}
