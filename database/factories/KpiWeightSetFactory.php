<?php

namespace Database\Factories;

use App\Enums\Kpi;
use App\Enums\SystemRole;
use App\Models\KpiWeightSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KpiWeightSet>
 */
class KpiWeightSetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role_key' => SystemRole::WarehouseWorker,
            'effective_month' => now()->addMonthNoOverflow()->format('Y-m'),
            'weights' => [Kpi::TasksOnTime->value => 50, Kpi::OperationsAccuracy->value => 50],
        ];
    }
}
