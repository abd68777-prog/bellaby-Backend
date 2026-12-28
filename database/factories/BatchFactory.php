<?php

namespace Database\Factories;

use App\Models\Batch;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Batch>
 */
class BatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => Item::factory(),
            'batch_no' => fake()->unique()->bothify('LOT-####-?'),
            'expiry_date' => now()->addYear()->format('Y-m-d'),
        ];
    }
}
