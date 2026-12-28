<?php

namespace Database\Factories;

use App\Enums\LocationType;
use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A warehouse. A representative's place and an agent's come with their account.
 *
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['type' => LocationType::Warehouse, 'name' => 'مستودع '.fake()->unique()->numerify('####')];
    }
}
