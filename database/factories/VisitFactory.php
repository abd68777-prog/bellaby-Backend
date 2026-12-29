<?php

namespace Database\Factories;

use App\Enums\ListKey;
use App\Models\ListEntry;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visit>
 */
class VisitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_uuid' => fake()->uuid(),
            'rep_id' => User::factory()->rep(),
            'visit_point_id' => VisitPoint::factory(),
            'started_at' => now(),
            'met' => true,
            'purpose_id' => ListEntry::factory()->state(['list_key' => ListKey::VisitPurposes]),
        ];
    }
}
