<?php

namespace Database\Factories;

use App\Enums\ListKey;
use App\Enums\ReturnStatus;
use App\Models\DamageReport;
use App\Models\ListEntry;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DamageReport>
 */
class DamageReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'location_id' => Location::factory(),
            'status' => ReturnStatus::Pending,
            'reason_id' => ListEntry::factory()->state(['list_key' => ListKey::DamageReasons]),
            'created_by' => User::factory(),
            'created_at' => now(),
        ];
    }
}
