<?php

namespace Database\Factories;

use App\Models\EmployeeProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EmployeeProfile> */
class EmployeeProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => null,
            'employee_number' => 'EMP-'.fake()->unique()->numerify('#####'),
            'full_name' => fake()->name(),
            'work_email' => fake()->unique()->safeEmail(),
            'job_title' => fake()->jobTitle(),
            'employment_status' => 'active',
            'organizational_unit_id' => null,
        ];
    }
}
