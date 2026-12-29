<?php

namespace Database\Factories;

use App\Models\SyncBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A push from a phone whose clock is right.
 *
 * @extends Factory<SyncBatch>
 */
class SyncBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rep_id' => User::factory()->rep(),
            'app_version' => '1.0.0',
            'device_time' => now(),
            'received_at' => now(),
        ];
    }
}
