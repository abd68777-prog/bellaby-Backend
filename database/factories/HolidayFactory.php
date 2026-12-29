<?php

namespace Database\Factories;

use App\Models\Holiday;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Holiday>
 */
class HolidayFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Unique by its day: two moments of the same one would clash.
            'date' => now()->addDays(fake()->unique()->numberBetween(1, 365))->format('Y-m-d'),
            'name' => fake()->words(2, true),
            'created_by' => User::factory(),
        ];
    }
}
