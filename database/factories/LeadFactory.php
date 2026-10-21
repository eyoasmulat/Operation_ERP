<?php

namespace Database\Factories;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    public function definition(): array
    {
        return [
            'number' => 'LEAD-'.fake()->unique()->numerify('######'),
            'source_id' => LeadSource::query()->first()?->id,
            'status' => LeadStatus::New,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('555-####'),
            'company_name' => fake()->company(),
            'owner_id' => User::factory(),
        ];
    }
}
