<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\UnitCost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitCost>
 */
class UnitCostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => Item::factory()->sample(),
            'amount' => '10.00',
            'starts_on' => now()->format('Y-m-d'),
            'created_by' => User::factory(),
        ];
    }
}
