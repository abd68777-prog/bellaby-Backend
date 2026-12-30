<?php

namespace Database\Factories;

use App\Enums\Priority;
use App\Enums\TaskSource;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'priority' => Priority::Normal,
            'source' => TaskSource::Manual,
            'status' => TaskStatus::New,
            'assigned_by' => User::factory(),
            'assignee_id' => User::factory(),
            'due_at' => now()->addDays(3),
        ];
    }

    /**
     * Still with the assignee, a day after it was due.
     */
    public function overdue(): static
    {
        return $this->state(fn (): array => ['due_at' => now()->subDay()]);
    }
}
