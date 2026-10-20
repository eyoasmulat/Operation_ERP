<?php

namespace Database\Factories;

use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkSchedule> */
class WorkScheduleFactory extends Factory
{
    /** A complete, active schedule. Tests supply their own hours; nothing in the application knows them. */
    public function definition(): array
    {
        return [
            'key' => null,
            'name' => 'Schedule '.fake()->unique()->numerify('####'),
            'is_default' => false,
            'status' => WorkSchedule::ACTIVE,
            'start_time' => '09:00',
            'end_time' => '17:00',
            'working_days' => [1, 2, 3, 4, 5],
            'grace_minutes' => 10,
            'timezone' => 'UTC',
            'break_minutes' => 60,
        ];
    }

    public function default(): static
    {
        return $this->state(fn () => ['key' => WorkSchedule::DEFAULT_KEY, 'name' => 'Default schedule', 'is_default' => true]);
    }

    public function requiringConfiguration(): static
    {
        return $this->state(fn () => [
            'status' => WorkSchedule::REQUIRES_CONFIGURATION,
            'start_time' => null,
            'end_time' => null,
            'grace_minutes' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => WorkSchedule::INACTIVE]);
    }
}
