<?php

namespace Database\Factories;

use App\Enums\IntelType;
use App\Models\MarketIntel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketIntel>
 */
class MarketIntelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_uuid' => fake()->uuid(),
            'rep_id' => User::factory()->rep(),
            'type' => IntelType::NewProduct,
            'fields' => ['brand' => fake()->company(), 'product_name' => fake()->word()],
            'reported_at' => now(),
            'received_at' => now(),
        ];
    }
}
