<?php

namespace Database\Factories;

use App\Enums\CustomerPartyType;
use App\Enums\CustomerStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'number' => 'CUS-'.fake()->unique()->numerify('######'),
            'party_type' => CustomerPartyType::Organization,
            'organization_id' => Organization::factory(),
            'contact_id' => null,
            'status' => CustomerStatus::Active,
            'owner_id' => User::factory(),
        ];
    }

    public function individual(): static
    {
        return $this->state(fn () => [
            'party_type' => CustomerPartyType::Individual,
            'organization_id' => null,
            'contact_id' => Contact::factory(),
        ]);
    }
}
