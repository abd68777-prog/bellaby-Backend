<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Enums\PlanVersionStatus;
use App\Models\PlanVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<PlanVersion>
 */
final class PlanRevisionDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::PlanRevision;
    }

    public function permission(): string
    {
        return PlanVersion::DECIDE;
    }

    public function screen(): string
    {
        return 'G16';
    }

    protected function waitingSinceColumn(): string
    {
        return 'requested_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return PlanVersion::query()
            ->with(['plan', 'requester'])
            ->where('status', PlanVersionStatus::Pending)
            // A delegate may not decide on their own request.
            ->unless($user->holdsPermissionTo($this->permission()), fn (Builder $revisions) => $revisions->where('requested_by', '!=', $user->id));
    }

    protected function describe(Model $record): array
    {
        return [
            'title' => "{$this->kind()->label()}: {$record->title()}",
            'requested_by' => $record->requester,
            'meta' => $record->plan->only(['department', 'month']),
            'due_at' => null,
        ];
    }
}
