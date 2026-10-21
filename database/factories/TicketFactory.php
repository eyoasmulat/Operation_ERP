<?php

namespace Database\Factories;

use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'number' => 'TCK-'.fake()->unique()->numerify('######'),
            'customer_id' => Customer::factory(),
            'subject' => fake()->sentence(6),
            'body' => fake()->paragraph(),
            'status' => TicketStatus::Open,
            'priority' => 'medium',
            'created_by' => User::factory(),
        ];
    }
}
