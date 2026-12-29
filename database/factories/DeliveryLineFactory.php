<?php

namespace Database\Factories;

use App\Models\Batch;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryLine>
 */
class DeliveryLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'delivery_id' => Delivery::factory(),
            'batch_id' => Batch::factory(),
            'quantity' => fake()->numberBetween(1, 20),
            'unit_price' => '10.00',
        ];
    }
}
