<?php

namespace Database\Factories;

use App\Enums\PlanVersionStatus;
use App\Models\MonthlyPlan;
use App\Models\PlanVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A revision that waits for a decision.
 *
 * @extends Factory<PlanVersion>
 */
class PlanVersionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'monthly_plan_id' => MonthlyPlan::factory(),
            'status' => PlanVersionStatus::Pending,
            'reason' => fake()->sentence(),
            'requested_by' => User::factory(),
            'requested_at' => now(),
        ];
    }
}
