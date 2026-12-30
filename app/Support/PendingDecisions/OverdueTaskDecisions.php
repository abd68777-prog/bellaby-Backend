<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One that was decided on and left open no longer waits, though it is overdue.
 *
 * @extends PendingDecisionSource<Task>
 */
final class OverdueTaskDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::OverdueTask;
    }

    public function permission(): string
    {
        return Task::RESOLVE;
    }

    public function screen(): string
    {
        return 'G07';
    }

    protected function waitingSinceColumn(): string
    {
        return 'due_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return Task::query()
            ->overdue()
            ->whereNull('overdue_settled_at')
            ->with(['assignee', 'assigner'])
            // A delegate may not decide on their own task.
            ->unless($user->holdsPermissionTo($this->permission()), fn (Builder $tasks) => $tasks->where('assignee_id', '!=', $user->id));
    }

    protected function describe(Model $record): array
    {
        return [
            'title' => "{$this->kind()->label()}: {$record->title}",
            // Nobody asked: the task ran late.
            'requested_by' => null,
            'meta' => ['assignee' => $record->assignee->name, 'assigned_by' => $record->assigner->name],
            'due_at' => null,
        ];
    }
}
