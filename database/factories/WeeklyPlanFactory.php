<?php

namespace Database\Factories;

use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\StatusTransitions;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeeklyPlan>
 */
class WeeklyPlanFactory extends Factory
{
    protected $model = WeeklyPlan::class;

    public function definition(): array
    {
        $start = now()->startOfWeek();
        $owner = User::factory()->create();

        return [
            'plan_number' => 'WPL-'.fake()->unique()->numerify('####'),
            'title' => fake()->optional()->sentence(3),
            'notes' => fake()->optional()->sentence(),
            'period_start' => $start->toDateString(),
            'period_end' => $start->copy()->endOfWeek()->toDateString(),
            'organizational_unit_id' => OrganizationalUnit::factory(),
            'project_id' => null,
            'owner_user_id' => $owner->id,
            'reviewer_user_id' => $owner->id,
            'status' => app(StatusTransitions::class)->initial('weekly_plan'),
            'created_by' => $owner->id,
        ];
    }
}
