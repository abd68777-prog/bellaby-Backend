<?php

namespace App\Alerts;

use App\Models\Delivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Debts that reached a point of their payment date, announced once each to the
 * agency's accounts.
 */
abstract class PaymentAlert implements ScheduledAlert
{
    /**
     * @param  Builder<Delivery>  $deliveries
     */
    abstract protected function limit(Builder $deliveries): void;

    /**
     * @return iterable<DueAlert>
     */
    public function due(): iterable
    {
        $deliveries = Delivery::query()->open()->with('customer')->tap($this->limit(...));
        $accounts = User::query()->whereNotNull('agent_id')->whereNull('deactivated_at')->get()->groupBy('agent_id');
        $others = $this->otherRecipients();

        foreach ($deliveries->lazyById() as $delivery) {
            yield new DueAlert(
                $delivery->id,
                "{$delivery->reference()} — {$delivery->customer->name}",
                [...$accounts->get($delivery->agent_id, []), ...$others],
            );
        }
    }

    /**
     * @return list<User>
     */
    protected function otherRecipients(): array
    {
        return [];
    }
}
