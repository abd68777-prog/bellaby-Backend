<?php

namespace Database\Factories;

use App\Enums\CloseSource;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An open day that started now.
 *
 * @extends Factory<AttendanceSession>
 */
class AttendanceSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_uuid' => fake()->uuid(),
            'rep_id' => User::factory()->rep(),
            'started_at' => now(),
            'work_date' => fn (array $attributes): string => app(BusinessCalendar::class)->dateOf(CarbonImmutable::parse($attributes['started_at'])),
            'planned_visits' => 5,
            'start_lat' => 33.5138,
            'start_lng' => 36.2765,
            'start_accuracy_m' => 10,
        ];
    }

    /**
     * Ended a number of hours after it started.
     */
    public function closed(int $hours = 8, CloseSource $source = CloseSource::Manual): static
    {
        return $this->state(fn (): array => [
            'ended_at' => fn (array $attributes): CarbonImmutable => CarbonImmutable::parse($attributes['started_at'])->addHours($hours),
            'close_source' => $source,
        ]);
    }
}
