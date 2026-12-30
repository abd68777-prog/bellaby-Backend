<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Enums\TaskSource;
use App\Enums\TaskStatus;
use App\Models\PeriodicReport;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What heads handed in of the work they planned for themselves, which the
 * executive gave them by approving their report.
 *
 * @extends PendingDecisionSource<Task>
 */
final class PlanItemTaskDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::PlanItemTask;
    }

    public function permission(): string
    {
        return PeriodicReport::DECIDE;
    }

    public function screen(): string
    {
        return 'G07';
    }

    /**
     * Handing it in was the last change to it.
     */
    protected function waitingSinceColumn(): string
    {
        return 'updated_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return Task::query()
            ->where('source', TaskSource::Plan)
            ->where('status', TaskStatus::Submitted)
            ->where('assigned_by', ($user->actingOnBehalfOf($this->permission()) ?? $user)->id)
            // A delegate may not decide on their own task.
            ->where('assignee_id', '!=', $user->id)
            ->with('assignee');
    }

    protected function describe(Model $record): array
    {
        return [
            'title' => "{$this->kind()->label()}: {$record->title}",
            'requested_by' => $record->assignee,
            'meta' => ['periodic_report_id' => $record->periodic_report_id],
            'due_at' => $record->due_at,
        ];
    }
}
