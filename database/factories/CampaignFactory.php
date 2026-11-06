<?php

namespace Database\Factories;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    protected $model = Campaign::class;

    public function definition(): array
    {
        return [
            'number' => 'CMP-'.date('Y').'-'.fake()->unique()->numerify('######'),
            'name' => fake()->catchPhrase().' Campaign',
            'code' => strtoupper(fake()->unique()->bothify('CAMP-##??')),
            'type' => fake()->randomElement(['email', 'paid_search', 'paid_social', 'event', 'webinar', 'content', 'referral', 'outbound']),
            'channel' => 'Digital',
            'objective' => fake()->sentence(),
            'status' => 'active',
            'owner_id' => User::factory(),
            'currency' => 'USD',
            'planned_budget' => fake()->numberBetween(1000, 50000),
            'actual_spend' => fake()->numberBetween(500, 25000),
        ];
    }
}

