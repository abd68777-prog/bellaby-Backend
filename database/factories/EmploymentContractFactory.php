<?php

namespace Database\Factories;

use App\Models\EmploymentContract;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmploymentContract>
 */
class EmploymentContractFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'salary' => '850.00',
        ];
    }
}
