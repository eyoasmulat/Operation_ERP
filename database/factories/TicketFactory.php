<?php

namespace Database\Factories;

use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\StatusTransitions;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    public function definition(): array
    {
        $type = TicketType::query()->active()->first()
            ?? TicketType::query()->create([
                'name' => 'Operational issue',
                'code' => 'OPS_ISSUE_'.fake()->unique()->numerify('###'),
                'kind' => TicketType::KIND_ISSUE,
                'is_active' => true,
            ]);

        $reporter = User::factory()->create();

        return [
            'ticket_number' => 'TKT-'.fake()->unique()->numerify('####'),
            'ticket_type_id' => $type->id,
            'title' => fake()->sentence(4),
            'description' => fake()->optional()->paragraph(),
            'status' => app(StatusTransitions::class)->initial('ticket') ?? 'new',
            'severity' => 'medium',
            'priority' => 'medium',
            'reporter_user_id' => $reporter->id,
            'owner_user_id' => $reporter->id,
            'reported_on' => now()->toDateString(),
            'created_by' => $reporter->id,
        ];
    }
}
