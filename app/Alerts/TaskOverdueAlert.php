<?php

namespace App\Alerts;

use App\Enums\NotificationType;
use App\Models\Delegation;
use App\Models\Task;
use App\Models\User;

/**
 * Overdue tasks, told once for each time they were due to those who do them,
 * those who gave them, and those who may decide on them.
 */
final readonly class TaskOverdueAlert implements ScheduledAlert
{
    public function type(): NotificationType
    {
        return NotificationType::TaskOverdue;
    }

    /**
     * @return iterable<DueAlert>
     */
    public function due(): iterable
    {
        $deciders = User::permission(Task::RESOLVE)->whereNull('deactivated_at')->get();
        $delegates = Delegation::query()->current()->whereIn('delegator_id', $deciders->modelKeys())->with('delegate')->get()
            ->map(fn (Delegation $delegation): User => $delegation->delegate);

        foreach (Task::query()->overdue()->with(['assignee', 'assigner'])->lazyById() as $task) {
            yield new DueAlert(
                $task->id,
                $task->title,
                collect([$task->assignee, $task->assigner, ...$deciders, ...$delegates])
                    ->unique('id')
                    ->reject(fn (User $user): bool => $user->isDeactivated()),
                // Given again with another date, it is announced again.
                $task->due_at->toIso8601ZuluString(),
            );
        }
    }
}
