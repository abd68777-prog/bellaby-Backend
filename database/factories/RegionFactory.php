<?php

namespace Database\Factories;

use App\Enums\RegionClass;
use App\Models\Country;
use App\Models\Region;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Region>
 */
class RegionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'country_id' => fn () => Country::query()->value('id'),
            'name' => fake()->unique()->words(2, true),
            'class' => RegionClass::A,
        ];
    }
}
