<?php

namespace Database\Factories;

use App\Enums\AgentReturnStatus;
use App\Enums\ListKey;
use App\Models\Agent;
use App\Models\AgentReturn;
use App\Models\ListEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A return without lines: it holds no stock.
 *
 * @extends Factory<AgentReturn>
 */
class AgentReturnFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'agent_id' => Agent::factory(),
            'status' => AgentReturnStatus::Pending,
            'reason_id' => ListEntry::factory()->state(['list_key' => ListKey::AgentReturnReasons]),
            'created_by' => User::factory(),
            'created_at' => now(),
        ];
    }
}
