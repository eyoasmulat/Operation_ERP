<?php

namespace Database\Factories;

use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LeaveType> */
class LeaveTypeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Type '.fake()->unique()->numerify('####'),
            'code' => 'T'.fake()->unique()->numerify('####'),
            'description' => null,
            'annual_days' => 20,
            'requires_approval' => true,
            'allows_half_day' => true,
            'day_counting' => LeaveType::COUNT_WORKING,
            'requires_document' => false,
            'is_active' => true,
        ];
    }
}
