<?php

namespace Database\Factories;

use App\Enums\Department;
use App\Enums\PlanVersionStatus;
use App\Models\MonthlyPlan;
use App\Models\PlanVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * As it was first approved, without targets: `SavePlan` makes one with them.
 *
 * @extends Factory<MonthlyPlan>
 */
class MonthlyPlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department' => Department::Sales,
            'month' => now()->format('Y-m'),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (MonthlyPlan $plan) => PlanVersion::factory()->create([
            'monthly_plan_id' => $plan->id,
            'version' => 1,
            'status' => PlanVersionStatus::Approved,
            'reason' => null,
            'requested_by' => null,
            'requested_at' => null,
            'decided_at' => now(),
        ]));
    }
}
