<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Enums\ReturnStatus;
use App\Models\CustomerReturn;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<CustomerReturn>
 */
final class CustomerReturnDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::CustomerReturn;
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
        return CustomerReturn::query()
            ->visibleTo($user)
            ->with(['line.delivery.customer', 'line.delivery.agent', 'creator'])
            ->where('status', ReturnStatus::Pending)
            // A delegate may not decide on their own return.
            ->unless($user->holdsPermissionTo($this->permission()), fn (Builder $returns) => $returns->where('created_by', '!=', $user->id));
    }

    protected function describe(Model $record): array
    {
        $delivery = $record->line->delivery;

        return [
            'title' => "{$this->kind()->label()}: {$delivery->customer->name}",
            'requested_by' => $record->creator,
            'meta' => ['agent' => $delivery->agent->name, 'reference' => $record->reference(), 'quantity' => $record->quantity],
            'due_at' => null,
        ];
    }
}
