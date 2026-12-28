<?php

namespace Database\Factories;

use App\Enums\RecallEventType;
use App\Models\Batch;
use App\Models\RecallEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecallEvent>
 */
class RecallEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => RecallEventType::Suspend,
            'batch_id' => Batch::factory(),
            'reason' => fake()->sentence(),
            'user_id' => User::factory(),
            'occurred_at' => now(),
        ];
    }
}
