<?php

namespace Database\Factories;

use App\Models\OrganizationalUnit;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Task> */
class TaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'task_number' => 'TSK-2026-'.fake()->unique()->numerify('####'),
            'project_id' => null,
            'title' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'organizational_unit_id' => OrganizationalUnit::factory(),
            'owner_user_id' => User::factory(),
            'assignee_user_id' => null,
            'priority' => 'medium',
            'status' => 'todo',
            'start_date' => null,
            'due_date' => now()->addDays(30)->toDateString(),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Task $task): void {
            $task->original_due_date ??= $task->due_date;
        });
    }

    public function status(string $status): static
    {
        return $this->state(['status' => $status]);
    }
}
