<?php

namespace Database\Factories;

use App\Enums\Finance\AccountType;
use App\Models\FinanceAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinanceAccount>
 */
class FinanceAccountFactory extends Factory
{
    protected $model = FinanceAccount::class;

    public function definition(): array
    {
        $type = fake()->randomElement(AccountType::cases());

        return [
            'code' => (string) fake()->unique()->numberBetween(1000, 9999),
            'name' => fake()->words(3, true),
            'type' => $type->value,
            'parent_id' => null,
            'normal_balance' => $type->normalBalance(),
            'currency' => 'ETB',
            'is_system' => false,
            'is_active' => true,
            'description' => fake()->optional()->sentence(),
            'created_by' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function system(): static
    {
        return $this->state(fn (): array => ['is_system' => true]);
    }
}
