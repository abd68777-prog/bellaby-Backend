<?php

namespace Database\Factories;

use App\Enums\SystemRole;
use App\Models\MonthlyScore;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthlyScore>
 */
class MonthlyScoreFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'month' => now()->subMonthNoOverflow()->format('Y-m'),
            'role_key' => SystemRole::WarehouseWorker,
            'has_manual_item' => false,
        ];
    }
}
