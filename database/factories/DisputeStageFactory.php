<?php

namespace Database\Factories;

use App\Models\Dispute;
use App\Models\DisputeStage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DisputeStage>
 */
class DisputeStageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dispute_id' => Dispute::factory(),
            'stage' => 1,
            'summary' => fake()->sentence(),
            'done_by' => User::factory(),
            'done_at' => now(),
        ];
    }
}
