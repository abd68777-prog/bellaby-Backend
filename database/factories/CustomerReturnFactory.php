<?php

namespace Database\Factories;

use App\Enums\ListKey;
use App\Enums\ReturnStatus;
use App\Models\CustomerReturn;
use App\Models\DeliveryLine;
use App\Models\ListEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The line's counters stay as they are.
 *
 * @extends Factory<CustomerReturn>
 */
class CustomerReturnFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'delivery_line_id' => DeliveryLine::factory(),
            'quantity' => 1,
            'reason_id' => ListEntry::factory()->state(['list_key' => ListKey::ReturnReasons]),
            'status' => ReturnStatus::Pending,
            'created_by' => User::factory(),
            'created_at' => now(),
        ];
    }
}
