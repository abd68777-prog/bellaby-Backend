<?php

namespace Database\Factories;

use App\Models\Batch;
use App\Models\DamageReport;
use App\Models\DamageReportLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DamageReportLine>
 */
class DamageReportLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'damage_report_id' => DamageReport::factory(),
            'batch_id' => Batch::factory(),
            'quantity' => 1,
        ];
    }
}
