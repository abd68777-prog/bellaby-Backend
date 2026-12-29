<?php

namespace App\Support\PendingDecisions;

use App\Enums\DeliveryRequestType;
use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<Delivery>
 */
abstract class DeliveryDecisions extends PendingDecisionSource
{
    abstract protected function requestType(): DeliveryRequestType;

    public function permission(): string
    {
        return 'deliveries.approve';
    }

    public function screen(): string
    {
        return 'I21';
    }

    protected function waitingSinceColumn(): string
    {
        return 'requested_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return Delivery::query()
            ->visibleTo($user)
            ->with(['customer', 'agent', 'requester'])
            ->where('status', DeliveryStatus::ApprovalPending)
            ->where('request_type', $this->requestType())
            // A delegate may not decide on a delivery or a request of theirs.
            ->unless($user->holdsPermissionTo($this->permission()), fn (Builder $deliveries) => $deliveries->where('created_by', '!=', $user->id)->where('requested_by', '!=', $user->id));
    }

    protected function describe(Model $record): array
    {
        return [
            'title' => "{$this->kind()->label()}: {$record->customer->name}",
            'requested_by' => $record->requester,
            'meta' => ['agent' => $record->agent->name, 'reference' => $record->reference(), 'value' => $record->estimated_value],
            'due_at' => null,
        ];
    }
}
