<?php

namespace Database\Factories;

use App\Models\CrmSegment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrmSegment>
 */
class CrmSegmentFactory extends Factory
{
    protected $model = CrmSegment::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true).' Segment',
            'description' => fake()->sentence(),
            'entity_type' => fake()->randomElement(['lead', 'contact', 'customer', 'organization']),
            'segment_type' => 'dynamic',
            'filter_rules_json' => [],
            'owner_id' => User::factory(),
            'is_active' => true,
        ];
    }
}

