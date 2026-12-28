<?php

namespace Database\Factories;

use App\Enums\SampleRequestStatus;
use App\Models\SampleRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SampleRequest>
 */
class SampleRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rep_id' => User::factory()->rep(),
            'requested_by' => User::factory(),
            'status' => SampleRequestStatus::New,
            'reason' => fake()->sentence(),
            'created_at' => now(),
        ];
    }
}
