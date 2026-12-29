<?php

namespace App\Support\PendingDecisions;

use App\Enums\AgentReturnStatus;
use App\Enums\PendingDecisionKind;
use App\Models\AgentReturn;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<AgentReturn>
 */
final class AgentReturnDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::AgentReturn;
    }

    public function permission(): string
    {
        return 'returns.decide';
    }

    public function screen(): string
    {
        return 'M08';
    }

    protected function waitingSinceColumn(): string
    {
        return 'created_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return AgentReturn::query()
            ->visibleTo($user)
            ->with(['agent', 'creator'])
            ->where('status', AgentReturnStatus::Pending)
            // A delegate may not decide on their own return.
            ->unless($user->holdsPermissionTo($this->permission()), fn (Builder $returns) => $returns->where('created_by', '!=', $user->id));
    }

    protected function describe(Model $record): array
    {
        return [
            'title' => "{$this->kind()->label()}: {$record->agent->name}",
            'requested_by' => $record->creator,
            'meta' => ['agent' => $record->agent->name, 'reference' => $record->reference()],
            'due_at' => null,
        ];
    }
}
