<?php

namespace Database\Factories;

use App\Enums\DisputeSource;
use App\Enums\DisputeStatus;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A file opened directly, at its first stage.
 *
 * @extends Factory<Dispute>
 */
class DisputeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'source' => DisputeSource::Direct,
            'status' => DisputeStatus::Stage1,
            'status_changed_at' => now(),
            'opened_by' => User::factory(),
            'status_changed_by' => fn (array $attributes): mixed => $attributes['opened_by'],
            'created_at' => now(),
            'closed_at' => fn (array $attributes): mixed => in_array($attributes['status'], DisputeStatus::closed(), true) ? now() : null,
        ];
    }

    /**
     * At a stage, without the records of those before it.
     */
    public function atStage(int $stage): static
    {
        return $this->state(['status' => DisputeStatus::atStage($stage)]);
    }

    public function awaitingDecision(): static
    {
        return $this->state([
            'status' => DisputeStatus::AwaitingDecision,
            'recommendation' => fake()->sentence(),
            'recommended_at' => now(),
        ]);
    }
}
