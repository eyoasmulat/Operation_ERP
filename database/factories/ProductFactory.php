<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sku' => strtoupper(fake()->unique()->bothify('SKU-###??')),
            'name' => fake()->words(3, true),
            'type' => 'service',
            'unit_price' => fake()->randomFloat(2, 100, 9000),
            'currency' => 'USD',
            'is_active' => true,
        ];
    }
}
