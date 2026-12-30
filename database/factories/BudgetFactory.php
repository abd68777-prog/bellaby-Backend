<?php

namespace Database\Factories;

use App\Models\Budget;
use App\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Budget>
 */
class BudgetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'month' => now()->format('Y-m'),
            'expense_category_id' => ExpenseCategory::factory(),
            'amount' => '500.00',
        ];
    }
}
