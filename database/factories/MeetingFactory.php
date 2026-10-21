<?php

namespace Database\Factories;

use App\Models\Meeting;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\StatusTransitions;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meeting>
 */
class MeetingFactory extends Factory
{
    protected $model = Meeting::class;

    public function definition(): array
    {
        $organizer = User::factory()->create();
        $start = now()->addDay()->setTime(10, 0);

        return [
            'meeting_number' => 'MTG-'.fake()->unique()->numerify('####'),
            'title' => fake()->sentence(3),
            'description' => fake()->optional()->sentence(),
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'location' => fake()->optional()->word(),
            'organizational_unit_id' => OrganizationalUnit::factory(),
            'project_id' => null,
            'organizer_user_id' => $organizer->id,
            'agenda' => null,
            'notes' => null,
            'decisions' => null,
            'status' => app(StatusTransitions::class)->initial('meeting'),
            'created_by' => $organizer->id,
        ];
    }
}
