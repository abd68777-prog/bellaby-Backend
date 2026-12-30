<?php

namespace Database\Factories;

use App\Models\Investigation;
use App\Models\InvestigationStage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvestigationStage>
 */
class InvestigationStageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'investigation_id' => Investigation::factory(),
            'stage' => 1,
            'summary' => fake()->sentence(),
            'done_by' => User::factory(),
            'done_at' => now(),
        ];
    }
}
