<?php

namespace Database\Factories;

use App\Models\ComparisonGroup;
use App\Models\ComparisonGroupSet;
use App\Models\ComparisonGroupVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ComparisonGroupVersion>
 */
class ComparisonGroupVersionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'comparison_group_set_id' => ComparisonGroupSet::factory(),
            'comparison_group_id' => ComparisonGroup::factory(),
            'name' => fake()->unique()->words(2, true),
            'role_keys' => [],
            'agent_coefficient' => 1,
        ];
    }
}
