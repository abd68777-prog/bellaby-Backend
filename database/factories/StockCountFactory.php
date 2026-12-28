<?php

namespace Database\Factories;

use App\Enums\StockCountStatus;
use App\Models\Location;
use App\Models\StockCount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCount>
 */
class StockCountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'location_id' => Location::factory(),
            'status' => StockCountStatus::InProgress,
            'created_by' => User::factory(),
            'created_at' => now(),
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn (): array => ['status' => StockCountStatus::Submitted, 'submitted_at' => now()]);
    }
}
