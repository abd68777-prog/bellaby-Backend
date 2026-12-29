<?php

namespace Database\Factories;

use App\Enums\ListKey;
use App\Models\Governorate;
use App\Models\ListEntry;
use App\Models\User;
use App\Models\VisitPoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VisitPoint>
 */
class VisitPointFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type_id' => ListEntry::factory()->state(['list_key' => ListKey::VisitPointTypes]),
            'name' => fake()->unique()->company(),
            'governorate_id' => Governorate::factory(),
            'lat' => fake()->latitude(33, 37),
            'lng' => fake()->longitude(35, 42),
            'accuracy_m' => 10,
            'created_by' => User::factory()->rep(),
        ];
    }
}
