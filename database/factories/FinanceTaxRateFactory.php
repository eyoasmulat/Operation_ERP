<?php

namespace Database\Factories;

use App\Enums\Finance\TaxType;
use App\Models\FinanceTaxRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinanceTaxRate>
 */
class FinanceTaxRateFactory extends Factory
{
    protected $model = FinanceTaxRate::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('TAX???')),
            'name' => fake()->words(2, true).' Tax',
            'rate' => 15.0000,
            'type' => TaxType::Vat->value,
            'is_inclusive' => false,
            'tax_account_id' => null,
            'is_default' => false,
            'is_active' => true,
            'description' => null,
            'created_by' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
