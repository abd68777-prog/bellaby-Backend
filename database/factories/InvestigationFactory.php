<?php

namespace Database\Factories;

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
            'opened_by' => User::factory(),
        ];
    }
}
