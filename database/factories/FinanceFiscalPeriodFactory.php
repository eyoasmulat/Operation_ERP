<?php

namespace Database\Factories;

use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceFiscalPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinanceFiscalPeriod>
 */
class FinanceFiscalPeriodFactory extends Factory
{
    protected $model = FinanceFiscalPeriod::class;

    public function definition(): array
    {
        $year = (int) now()->format('Y');

        return [
            'name' => "FY {$year}",
            'fiscal_year' => $year,
            'starts_on' => "{$year}-01-01",
            'ends_on' => "{$year}-12-31",
            'status' => FiscalPeriodStatus::Open->value,
            'closed_at' => null,
            'closed_by' => null,
            'created_by' => null,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'status' => FiscalPeriodStatus::Closed->value,
            'closed_at' => now(),
        ]);
    }
}
