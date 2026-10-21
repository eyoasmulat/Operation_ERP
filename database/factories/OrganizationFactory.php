<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'number' => 'ORG-'.fake()->unique()->numerify('######'),
            'name' => fake()->unique()->company(),
            'email' => fake()->companyEmail(),
            'phone' => fake()->numerify('555-####'),
            'city' => fake()->city(),
            'country' => fake()->country(),
            'owner_id' => User::factory(),
        ];
    }
}
