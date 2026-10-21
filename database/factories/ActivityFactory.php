<?php

namespace Database\Factories;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'number' => 'ACT-'.fake()->unique()->numerify('######'),
            'type' => ActivityType::Task,
            'subject' => fake()->sentence(4),
            'status' => ActivityStatus::Open,
            'related_type' => CrmEntityType::Lead,
            'related_id' => Lead::factory(),
            'owner_id' => User::factory(),
        ];
    }
}
