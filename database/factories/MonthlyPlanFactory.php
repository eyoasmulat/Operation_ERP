<?php

namespace Database\Factories;

use App\Models\MonthlyPlan;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\StatusTransitions;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthlyPlan>
 */
class MonthlyPlanFactory extends Factory
{
    protected $model = MonthlyPlan::class;

    public function definition(): array
    {
        $start = now()->startOfMonth();
        $owner = User::factory()->create();

        return [
            'plan_number' => 'MPL-'.fake()->unique()->numerify('####'),
            'title' => fake()->optional()->sentence(3),
            'notes' => fake()->optional()->sentence(),
            'period_start' => $start->toDateString(),
            'period_end' => $start->copy()->endOfMonth()->toDateString(),
            'organizational_unit_id' => OrganizationalUnit::factory(),
            'project_id' => null,
            'owner_user_id' => $owner->id,
            'reviewer_user_id' => $owner->id,
            'status' => app(StatusTransitions::class)->initial('monthly_plan'),
            'created_by' => $owner->id,
        ];
    }
}
