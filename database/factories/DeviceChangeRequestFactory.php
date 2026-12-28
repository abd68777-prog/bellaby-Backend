<?php

namespace Database\Factories;

use App\Enums\DeviceChangeRequestStatus;
use App\Models\DeviceChangeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceChangeRequest>
 */
class DeviceChangeRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->rep(),
            'device_identifier' => fake()->unique()->uuid(),
            'device_name' => 'Samsung A25',
            'app_version' => '1.0.0',
            'status' => DeviceChangeRequestStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['status' => DeviceChangeRequestStatus::Approved, 'decided_at' => now()]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => ['status' => DeviceChangeRequestStatus::Rejected, 'decided_at' => now(), 'reason' => 'Unknown phone']);
    }
}
