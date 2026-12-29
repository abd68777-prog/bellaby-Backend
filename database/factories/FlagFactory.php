<?php

namespace Database\Factories;

use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Models\Flag;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An open flag about a visit's location.
 *
 * @extends Factory<Flag>
 */
class FlagFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => FlagType::MockLocation,
            'subject_user_id' => User::factory()->rep(),
            'ref_type' => FlagRefType::Visit,
            'ref_id' => fake()->unique()->numberBetween(1, 100000),
            'details' => ['provider' => null],
            'due_at' => now()->addDays(3),
        ];
    }
}
