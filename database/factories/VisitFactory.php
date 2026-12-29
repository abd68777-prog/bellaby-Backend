<?php

namespace Database\Factories;

use App\Enums\ListKey;
use App\Models\AttendanceSession;
use App\Models\ListEntry;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visit>
 */
class VisitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_uuid' => fake()->uuid(),
            'rep_id' => User::factory()->rep(),
            'visit_point_id' => VisitPoint::factory(),
            'started_at' => now(),
            'met' => true,
            'purpose_id' => ListEntry::factory()->state(['list_key' => ListKey::VisitPurposes]),
            'start_lat' => 33.5138,
            'start_lng' => 36.2765,
            'start_accuracy_m' => 10,
            'range_m_used' => 200,
            'received_at' => now(),
        ];
    }

    /**
     * Made during a day of its representative.
     */
    public function inSession(): static
    {
        return $this->state(fn (): array => [
            'attendance_session_id' => fn (array $attributes): int => AttendanceSession::factory()->create([
                'rep_id' => $attributes['rep_id'],
                'started_at' => $attributes['started_at'],
            ])->id,
        ]);
    }
}
