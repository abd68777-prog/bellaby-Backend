<?php

namespace Database\Factories;

use App\Models\Batch;
use App\Models\WithdrawRequest;
use App\Models\WithdrawRequestLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WithdrawRequestLine>
 */
class WithdrawRequestLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'withdraw_request_id' => WithdrawRequest::factory(),
            'batch_id' => Batch::factory(),
            'requested_quantity' => fake()->numberBetween(1, 50),
        ];
    }
}
