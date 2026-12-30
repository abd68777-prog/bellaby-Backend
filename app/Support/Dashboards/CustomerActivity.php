<?php

namespace App\Support\Dashboards;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The customers who received a delivery in a month, called active, and how many
 * of them had received one before it, in that month or earlier: they ordered
 * again.
 */
final readonly class CustomerActivity
{
    /**
     * @param  Builder<Delivery>  $deliveries  Already limited to what the viewer sees.
     * @return array<int, array{active: int, returning: int}> By the governorate's id.
     */
    public function byGovernorate(Builder $deliveries, DashboardCriteria $criteria): array
    {
        return $this->byColumn($deliveries, $criteria, 'customers.governorate_id');
    }

    /**
     * @param  Builder<Delivery>  $deliveries
     * @return array<int, array{active: int, returning: int}> By the agent's id.
     */
    public function byAgent(Builder $deliveries, DashboardCriteria $criteria): array
    {
        return $this->byColumn($deliveries, $criteria, 'customers.agent_id');
    }

    /**
     * @param  Builder<Delivery>  $deliveries
     * @return array<int, array{active: int, returning: int}>
     */
    private function byColumn(Builder $deliveries, DashboardCriteria $criteria, string $column): array
    {
        $month = $criteria->ofMonth();
        $received = $month->applyPeriod((clone $deliveries)->where('deliveries.status', '!=', DeliveryStatus::Cancelled), 'deliveries.delivered_at')
            ->toBase()
            ->groupBy('deliveries.customer_id')
            ->selectRaw('deliveries.customer_id, COUNT(*) AS deliveries_count, MIN(deliveries.delivered_at) AS first_in_month');

        return DB::table('customers')
            ->joinSub($received, 'received', 'received.customer_id', '=', 'customers.id')
            ->groupBy($column)
            ->select("{$column} as group_id")
            ->selectRaw('COUNT(*) AS active')
            ->selectRaw('SUM(received.deliveries_count > 1 OR customers.first_delivery_at < received.first_in_month) AS returning_count')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->group_id => [
                'active' => (int) $row->active,
                'returning' => (int) $row->returning_count,
            ]])
            ->all();
    }

    /**
     * @param  Builder<Delivery>  $deliveries  Already limited to what the viewer sees.
     */
    public function reorderRate(Builder $deliveries, DashboardCriteria $criteria): float
    {
        $rows = $this->byGovernorate($deliveries, $criteria);

        return Percentage::of(array_sum(array_column($rows, 'returning')), array_sum(array_column($rows, 'active')));
    }
}
