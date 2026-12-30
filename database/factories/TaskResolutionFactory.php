<?php

namespace Database\Factories;

use App\Enums\TaskResolutionAction;
use App\Models\Task;
use App\Models\TaskResolution;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskResolution>
 */
class TaskResolutionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'assignee_id' => User::factory(),
            'action' => TaskResolutionAction::Close,
            'reason' => fake()->sentence(3),
            'decided_by' => User::factory(),
        ];
    }
}
