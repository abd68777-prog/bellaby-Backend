<?php

namespace Database\Factories;

use App\Models\AgentReturn;
use App\Models\AgentReturnLine;
use App\Models\Batch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgentReturnLine>
 */
class AgentReturnLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'agent_return_id' => AgentReturn::factory(),
            'batch_id' => Batch::factory(),
            'quantity' => fake()->numberBetween(1, 20),
        ];
    }
}
