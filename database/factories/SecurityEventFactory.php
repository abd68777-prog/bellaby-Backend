<?php

namespace Database\Factories;

use App\Enums\SecurityEventKind;
use App\Models\SecurityEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SecurityEvent>
 */
class SecurityEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => SecurityEventKind::UnknownEmail,
            'email' => fake()->unique()->safeEmail(),
            'ip' => fake()->ipv4(),
            'occurred_at' => now(),
        ];
    }

    public function handled(): static
    {
        return $this->state(fn (): array => ['handled_at' => now()]);
    }
}
