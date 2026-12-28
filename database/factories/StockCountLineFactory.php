<?php

namespace Database\Factories;

use App\Models\Batch;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCountLine>
 */
class StockCountLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stock_count_id' => StockCount::factory(),
            'batch_id' => Batch::factory(),
            'actual_qty' => 5,
            'expected_qty' => 5,
            'counted_at' => now(),
            'counted_by' => User::factory(),
            'last_movement_id' => 0,
        ];
    }
}
