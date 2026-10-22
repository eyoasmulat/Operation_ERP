<?php

namespace Database\Factories;

use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_number' => 'PRJ-2026-'.fake()->unique()->numerify('####'),
            'name' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'business_objective' => fake()->sentence(),
            'organizational_unit_id' => OrganizationalUnit::factory(),
            'owner_user_id' => User::factory(),
            'lead_user_id' => null,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2027-03-01',
            'priority' => 'medium',
            'status' => 'draft',
            'visibility' => Project::VISIBILITY_UNIT,
            'reporting_frequency' => 'none',
        ];
    }

    public function status(string $status): static
    {
        return $this->state(['status' => $status]);
    }

    public function restricted(): static
    {
        return $this->state(['visibility' => Project::VISIBILITY_RESTRICTED]);
    }
}
