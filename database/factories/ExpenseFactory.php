<?php

namespace Database\Factories;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'month' => now()->subMonthNoOverflow()->format('Y-m'),
            'expense_category_id' => ExpenseCategory::factory(),
            'amount' => '450.00',
            'entered_by' => User::factory(),
            'entered_at' => now(),
        ];
    }
}
