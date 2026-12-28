<?php

namespace Database\Factories;

use App\Enums\WithdrawStatus;
use App\Models\Location;
use App\Models\User;
use App\Models\WithdrawRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WithdrawRequest>
 */
class WithdrawRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rep_id' => User::factory()->rep(),
            'to_location_id' => Location::factory(),
            'status' => WithdrawStatus::Requested,
            'reason' => fake()->sentence(),
            'created_by' => User::factory(),
            'created_at' => now(),
        ];
    }
}
