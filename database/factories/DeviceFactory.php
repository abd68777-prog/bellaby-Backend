<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->rep(),
            'identifier' => fake()->unique()->uuid(),
            'name' => 'Samsung A15',
            'app_version' => '1.0.0',
            'bound_at' => now(),
        ];
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => ['revoked_at' => now(), 'revoke_reason' => 'Lost']);
    }
}
