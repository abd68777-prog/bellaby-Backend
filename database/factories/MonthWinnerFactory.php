<?php

namespace Database\Factories;

use App\Enums\MonthWinnerKind;
use App\Models\MonthWinner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthWinner>
 */
class MonthWinnerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'month' => now()->subMonthNoOverflow()->format('Y-m'),
            'kind' => MonthWinnerKind::Customer,
        ];
    }
}
