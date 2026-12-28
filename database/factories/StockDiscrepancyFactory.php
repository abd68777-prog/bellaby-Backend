<?php

namespace Database\Factories;

use App\Enums\DiscrepancySource;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockDiscrepancy;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockDiscrepancy>
 */
class StockDiscrepancyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'location_id' => Location::factory(),
            'item_id' => Item::factory(),
            'expected' => 10,
            'actual' => 8,
            'source' => DiscrepancySource::StockCount,
            'ref_type' => 'stock_count',
            'ref_id' => 1,
            'flag_id' => 1,
        ];
    }
}
