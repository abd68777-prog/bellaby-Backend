<?php

namespace App\Support\Dashboards;

use App\Enums\AgentReturnStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ReturnStatus;
use App\Models\AgentReturn;
use App\Models\Customer;
use App\Models\CustomerReturn;
use App\Models\Delivery;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the boards that follow sales have in common. The governorate is that of
 * the customer.
 */
final readonly class SalesFigures
{
    /**
     * @return Builder<Delivery>
     */
    public function deliveries(User $viewer, DashboardCriteria $criteria): Builder
    {
        return Delivery::query()
            ->visibleTo($viewer)
            ->when($criteria->agentId !== null, fn (Builder $query) => $query->where('deliveries.agent_id', $criteria->agentId))
            ->when($criteria->governorateId !== null, fn (Builder $query) => $query->whereRelation('customer', 'governorate_id', $criteria->governorateId));
    }

    /**
     * The value delivered in the month, less the returns accepted since.
     * Cancelled deliveries never happened; written off ones did.
     */
    public function deliveredValue(User $viewer, DashboardCriteria $criteria): Money
    {
        $delivered = $this->deliveries($viewer, $criteria)->where('deliveries.status', '!=', DeliveryStatus::Cancelled);

        return $this->value($criteria->ofMonth()->applyPeriod($delivered, 'deliveries.delivered_at'));
    }

    /**
     * What was confirmed as collected during the month, whenever it was due.
     */
    public function collectedValue(User $viewer, DashboardCriteria $criteria): Money
    {
        $collected = $this->deliveries($viewer, $criteria)->where('deliveries.status', DeliveryStatus::Paid);

        return $this->value($criteria->ofMonth()->applyPeriod($collected, 'deliveries.collected_at'));
    }

    /**
     * A customer is new in the month of their first delivery, not in the one
     * they were added in.
     */
    public function newCustomers(User $viewer, DashboardCriteria $criteria): int
    {
        $customers = Customer::query()
            ->visibleTo($viewer)
            ->when($criteria->agentId !== null, fn (Builder $query) => $query->where('customers.agent_id', $criteria->agentId))
            ->when($criteria->governorateId !== null, fn (Builder $query) => $query->where('customers.governorate_id', $criteria->governorateId));

        return $criteria->ofMonth()->applyPeriod($customers, 'customers.first_delivery_at')->count();
    }

    /**
     * The returns that wait for a decision now: those of customers, and those
     * of agents to the warehouse. An agent's governorates are all it works in.
     */
    public function pendingReturns(User $viewer, DashboardCriteria $criteria): int
    {
        $ofCustomers = CustomerReturn::query()
            ->visibleTo($viewer)
            ->where('customer_returns.status', ReturnStatus::Pending)
            ->whereHas('line.delivery', fn (Builder $deliveries) => $deliveries
                ->when($criteria->agentId !== null, fn (Builder $query) => $query->where('deliveries.agent_id', $criteria->agentId))
                ->when($criteria->governorateId !== null, fn (Builder $query) => $query->whereRelation('customer', 'governorate_id', $criteria->governorateId)));
        $ofAgents = AgentReturn::query()
            ->visibleTo($viewer)
            ->where('agent_returns.status', AgentReturnStatus::Pending)
            ->when($criteria->agentId !== null, fn (Builder $query) => $query->where('agent_returns.agent_id', $criteria->agentId))
            ->when($criteria->governorateId !== null, fn (Builder $query) => $query
                ->whereHas('agent.governorates', fn (Builder $governorates) => $governorates->whereKey($criteria->governorateId)));

        return $ofCustomers->count() + $ofAgents->count();
    }

    /**
     * @param  Builder<Delivery>  $deliveries
     */
    private function value(Builder $deliveries): Money
    {
        return Money::of((string) $deliveries->toBase()->selectRaw('COALESCE(SUM(deliveries.estimated_value), 0) AS total')->value('total'));
    }
}
