<?php

namespace Database\Factories;

use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Opportunity>
 */
class OpportunityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'number' => 'OPP-'.fake()->unique()->numerify('######'),
            'name' => fake()->catchPhrase(),
            'pipeline_stage_id' => PipelineStage::query()->orderBy('sort_order')->value('id'),
            'estimated_amount' => fake()->randomFloat(2, 1000, 50000),
            'currency' => 'USD',
            'owner_id' => User::factory(),
        ];
    }
}
