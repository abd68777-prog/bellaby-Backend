<?php

namespace Database\Factories;

use App\Enums\Department;
use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Models\PeriodicReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The draft of an optional report of today.
 *
 * @extends Factory<PeriodicReport>
 */
class PeriodicReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department' => Department::Accounting,
            'author_id' => User::factory(),
            'kind' => ReportKind::Daily,
            'period_start' => now()->toDateString(),
            'period_end' => now()->toDateString(),
            'status' => ReportStatus::Draft,
            'status_changed_at' => now(),
        ];
    }
}
