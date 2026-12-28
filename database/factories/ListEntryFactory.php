<?php

namespace Database\Factories;

use App\Enums\ListKey;
use App\Models\ListEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ListEntry>
 */
class ListEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'list_key' => ListKey::Specialties,
            'name' => fake()->unique()->words(2, true),
            'position' => 1,
        ];
    }
}
