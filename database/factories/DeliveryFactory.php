<?php

namespace Database\Factories;

use App\Enums\DeliveryStatus;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A delivery without lines: it moves no stock.
 *
 * @extends Factory<Delivery>
 */
class DeliveryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'agent_id' => fn (array $attributes): int => Customer::query()->findOrFail($attributes['customer_id'])->agent_id,
            'status' => DeliveryStatus::Unpaid,
            'delivered_at' => now(),
            'expected_payment_date' => now()->addDays(10)->toDateString(),
            'estimated_value' => '100.00',
            'created_by' => User::factory(),
        ];
    }
}
