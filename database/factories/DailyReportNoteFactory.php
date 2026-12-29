<?php

namespace Database\Factories;

use App\Models\DailyReport;
use App\Models\DailyReportNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyReportNote>
 */
class DailyReportNoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'daily_report_id' => DailyReport::factory(),
            'user_id' => User::factory()->rep(),
            'text' => fake()->sentence(),
        ];
    }
}
