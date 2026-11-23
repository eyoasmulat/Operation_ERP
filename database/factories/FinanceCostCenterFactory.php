<?php

namespace Database\Factories;

use App\Models\FinanceCostCenter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinanceCostCenter>
 */
class FinanceCostCenterFactory extends Factory
{
    protected $model = FinanceCostCenter::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('CC-###')),
            'name' => fake()->words(2, true).' Cost Center',
            'organizational_unit_id' => null,
            'project_id' => null,
            'manager_user_id' => null,
            'annual_budget' => fake()->randomFloat(2, 50000, 500000),
            'currency' => 'ETB',
            'is_active' => true,
            'description' => fake()->optional()->sentence(),
            'created_by' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
