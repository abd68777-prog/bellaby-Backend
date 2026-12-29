<?php

namespace Database\Factories;

use App\Models\Batch;
use App\Models\Visit;
use App\Models\VisitItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VisitItem>
 */
class VisitItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'visit_id' => Visit::factory(),
            'batch_id' => Batch::factory(),
            'item_id' => fn (array $attributes): int => Batch::query()->findOrFail($attributes['batch_id'])->item_id,
            'quantity' => 1,
        ];
    }
}
