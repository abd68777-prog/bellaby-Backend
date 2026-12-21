<?php

namespace Database\Factories;

use App\Enums\BlockType;
use App\Models\Block;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Block>
 */
class BlockFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => BlockType::Email,
            'value' => fake()->unique()->safeEmail(),
            'reason' => 'Suspicious attempts',
            'created_by' => User::factory(),
        ];
    }

    public function lifted(): static
    {
        return $this->state(fn (): array => ['lifted_at' => now(), 'lift_reason' => 'Reviewed']);
    }
}
