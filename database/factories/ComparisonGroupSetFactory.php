<?php

namespace Database\Factories;

use App\Models\ComparisonGroupSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ComparisonGroupSet>
 */
class ComparisonGroupSetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['effective_month' => now()->addMonthNoOverflow()->format('Y-m')];
    }
}
