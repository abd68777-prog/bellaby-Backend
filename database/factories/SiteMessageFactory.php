<?php

namespace Database\Factories;

use App\Enums\SiteMessageStatus;
use App\Enums\SiteMessageType;
use App\Models\SiteMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SiteMessage>
 */
class SiteMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+96394'.fake()->numerify('#######'),
            'type' => SiteMessageType::Inquiry,
            'message' => fake()->sentence(),
            'status' => SiteMessageStatus::New,
            'created_at' => now(),
        ];
    }

    public function handled(): static
    {
        return $this->state([
            'status' => SiteMessageStatus::Handled,
            'handled_by' => User::factory(),
            'handled_at' => now(),
            'handling_note' => fake()->sentence(),
        ]);
    }
}
