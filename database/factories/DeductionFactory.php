<?php

namespace Database\Factories;

use App\Enums\DeductionSource;
use App\Models\Deduction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Deduction>
 */
class DeductionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->rep(),
            'month' => now()->format('Y-m'),
            'amount' => '25.00',
            'source' => DeductionSource::Other,
            'reason' => fake()->sentence(3),
            'created_by' => User::factory(),
        ];
    }

    /**
     * The entry that takes a deduction back.
     */
    public function reversing(Deduction $deduction): static
    {
        return $this->state(fn (): array => [
            ...$deduction->only(['user_id', 'month', 'amount', 'source', 'task_id', 'investigation_id']),
            'reverses_id' => $deduction->id,
        ]);
    }
}
