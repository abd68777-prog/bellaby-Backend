<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemPrice>
 */
class ItemPriceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => Item::factory(),
            'amount' => '10.00',
            'starts_on' => now()->format('Y-m-d'),
            'created_by' => User::factory(),
        ];
    }
}
