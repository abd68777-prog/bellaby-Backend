<?php

namespace Database\Factories;

use App\Models\AttendanceSession;
use App\Models\DailyReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyReport>
 */
class DailyReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_uuid' => fake()->uuid(),
            'attendance_session_id' => AttendanceSession::factory()->closed(),
            'top_result' => fake()->sentence(),
            'top_problem' => fake()->sentence(),
            'next_day_plan' => fake()->sentence(),
            'submitted_at_device' => now(),
            'received_at' => now(),
        ];
    }
}
