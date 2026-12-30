<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\MonthlyCustomerScore;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthlyCustomerScore>
 */
class MonthlyCustomerScoreFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'month' => now()->subMonthNoOverflow()->format('Y-m'),
            'quantity' => 10,
            'deliveries_count' => 1,
            'items_count' => 1,
            'total' => '100.00',
        ];
    }
}
