<?php

namespace Database\Factories;

use App\Enums\Department;
use App\Enums\DeptRequestStatus;
use App\Models\DepartmentRequest;
use App\Models\PeriodicReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DepartmentRequest>
 */
class DepartmentRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'from_department' => Department::Accounting,
            'to_department' => Department::Logistics,
            'source_report_id' => PeriodicReport::factory(),
            'description' => fake()->sentence(),
            'status' => DeptRequestStatus::Open,
        ];
    }
}
