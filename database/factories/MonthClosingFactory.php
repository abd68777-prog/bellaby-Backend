<?php

namespace Database\Factories;

use App\Models\MonthClosing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthClosing>
 */
class MonthClosingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'month' => now()->subMonthNoOverflow()->format('Y-m'),
            'closed_at' => now(),
        ];
    }
}
