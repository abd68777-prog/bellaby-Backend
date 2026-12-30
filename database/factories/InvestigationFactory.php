<?php

namespace Database\Factories;

use App\Enums\Classification;
use App\Enums\InvestigationStatus;
use App\Models\Investigation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A file opened directly, at its first stage.
 *
 * @extends Factory<Investigation>
 */
class InvestigationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_user_id' => User::factory()->rep(),
            'title' => fake()->sentence(3),
            'status_changed_at' => now(),
            'opened_by' => User::factory(),
            'status_changed_by' => fn (array $attributes): mixed => $attributes['opened_by'],
        ];
    }

    /**
     * At a stage, without the records of those before it.
     */
    public function atStage(int $stage): static
    {
        return $this->state(['status' => InvestigationStatus::atStage($stage)]);
    }

    public function awaitingDecision(): static
    {
        return $this->state([
            'status' => InvestigationStatus::AwaitingDecision,
            'classification' => Classification::Negligence,
            'proposed_action' => fake()->sentence(),
        ]);
    }
}
