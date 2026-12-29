<?php

namespace Database\Factories;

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
            'rep_id' => User::factory()->rep(),
            'visit_point_id' => VisitPoint::factory(),
            'started_at' => now(),
        ];
    }
}
