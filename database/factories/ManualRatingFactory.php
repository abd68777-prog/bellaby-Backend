<?php

namespace Database\Factories;

use App\Enums\RatingScale;
use App\Models\ManualRating;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ManualRating>
 */
class ManualRatingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'month' => now()->subMonthNoOverflow()->format('Y-m'),
            'score' => RatingScale::VeryGood,
            'rated_by' => User::factory(),
            'rated_at' => now(),
        ];
    }
}
