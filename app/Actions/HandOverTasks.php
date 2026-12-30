<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * The open tasks that a closed account gave pass to whoever is above it, so
 * that someone can still review them and give them to others.
 */
final readonly class HandOverTasks
{
    /**
     * To their manager. To the executive when they have none who can take a
     * task, or when that manager is who does the task: nobody reviews their own
     * work. A task that nobody can take stays as it is.
     */
    public function handle(User $assigner): void
    {
        $tasks = Task::query()->open()->where('assigned_by', $assigner->id)->orderBy('id')->lockForUpdate()->get();

        if ($tasks->isEmpty()) {
            return;
        }

        $candidates = $this->candidates($assigner);

        foreach ($tasks as $task) {
            $heir = $candidates->first(fn (User $candidate): bool => $candidate->id !== $task->assignee_id);

            if ($heir !== null) {
                $task->audited(AuditAction::TaskReassign, fn () => $task->update(['assigned_by' => $heir->id]));
            }
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function candidates(User $assigner): Collection
    {
        $manager = $assigner->manager;
        $candidates = User::role(SystemRole::Executive->value)->whereNull('deactivated_at')->whereKeyNot($assigner->id)->orderBy('id')->get();

        if ($manager !== null && $manager->id !== $assigner->id && ! $manager->isDeactivated() && $manager->holdsPermissionTo('tasks.view')) {
            $candidates->prepend($manager);
        }

        return $candidates;
    }
}
