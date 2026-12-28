<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\SampleRequest;
use App\Models\SampleRequestLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SampleRequestLine>
 */
class SampleRequestLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sample_request_id' => SampleRequest::factory(),
            'item_id' => Item::factory()->sample(),
            'requested_quantity' => fake()->numberBetween(1, 50),
        ];
    }
}
