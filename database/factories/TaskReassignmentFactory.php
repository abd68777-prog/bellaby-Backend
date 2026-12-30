<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\TaskReassignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskReassignment>
 */
class TaskReassignmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'from_id' => User::factory(),
            'to_id' => User::factory(),
            'reason' => fake()->sentence(3),
            'previous_due_at' => now(),
            'reassigned_by' => User::factory(),
        ];
    }
}
