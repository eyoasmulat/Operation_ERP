<?php

namespace Database\Factories;

use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinanceTaxRate>
 */
class FinanceTaxRateFactory extends Factory
{
    protected $model = FinanceTaxRate::class;

    public function definition(): array
    {
        $taxType = FinanceTaxType::query()->firstOrCreate(
            ['code' => 'VAT'],
            ['name' => 'Value Added Tax (VAT)', 'is_active' => true],
        );

        return [
            'code' => strtoupper(fake()->unique()->lexify('TAX???')),
            'name' => fake()->words(2, true).' Tax',
            'rate' => 15.0000,
            'tax_type_id' => $taxType->id,
            'type' => $taxType->name,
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
