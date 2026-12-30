<?php

namespace App\Support\Plans;

use App\Enums\DeliveryStatus;
use App\Enums\PlanMetric;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Governorate;
use App\Models\PlanRow;
use App\Models\Visit;
use App\Support\Dashboards\DashboardCriteria;
use App\Support\Money;
use App\Support\Reports\CountedVisits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What was achieved of a plan's rows in its month. Always of the whole company:
 * whoever shows it decides who may see it.
 */
final readonly class PlanActuals
{
    /**
     * @param  Collection<int, PlanRow>  $rows  Of one plan.
     * @param  ?Builder<Visit>  $visits  The visits to count, those of the whole month by default.
     * @return array<int, int|float|null> By the row's id. Null for what is not recorded yet.
     */
    public function of(Collection $rows, string $month, ?Builder $visits = null): array
    {
        $visits ??= CountedVisits::ofEveryone((new DashboardCriteria($month))->ofMonth());
        $actuals = [];

        foreach ($rows->groupBy(fn (PlanRow $row): string => $row->metric->value) as $metric => $ofMetric) {
            $actuals += match (PlanMetric::from($metric)) {
                PlanMetric::Visits => $ofMetric->mapWithKeys(fn (PlanRow $row): array => [$row->id => (clone $visits)->count()])->all(),
                PlanMetric::CategoryVisits => $this->categoryVisits($ofMetric, $visits),
                PlanMetric::ItemDiscussions => $this->byItem($ofMetric, $this->discussions($visits)),
                PlanMetric::ItemSamples => $this->byItem($ofMetric, $this->samples($visits)),
                PlanMetric::SalesValue => $this->byAgentAndRegion($ofMetric, array_map(
                    fn (array $line): array => [...$line, 'actual' => $line['value']->toChartValue()],
                    $this->sales($month),
                )),
                PlanMetric::NewCustomers => $this->byAgentAndRegion($ofMetric, $this->newCustomers($month)),
                PlanMetric::ItemSalesValue => $this->byItem($ofMetric, array_map(fn (Money $value): float => $value->toChartValue(), $this->itemSales($month))),
                // The manager's visits come with BE-36.
                PlanMetric::ManagerVisits => $ofMetric->mapWithKeys(fn (PlanRow $row): array => [$row->id => null])->all(),
            };
        }

        return $actuals;
    }

    /**
     * What was delivered in the month, less the returns accepted since, by the
     * region each customer's governorate counts in that month. Cancelled
     * deliveries never happened; written off ones did.
     *
     * @return list<array{agent_id: int, region_id: ?int, value: Money}>
     */
    public function sales(string $month): array
    {
        $regions = $this->regionsIn($month);

        return array_values($this->deliveries($month)
            ->join('customers', 'customers.id', '=', 'deliveries.customer_id')
            ->toBase()
            ->groupBy('deliveries.agent_id', 'customers.governorate_id')
            ->select(['deliveries.agent_id', 'customers.governorate_id'])
            ->selectRaw('SUM(deliveries.estimated_value) AS value')
            ->get()
            ->map(fn (object $row): array => [
                'agent_id' => (int) $row->agent_id,
                'region_id' => $regions[$row->governorate_id] ?? null,
                'value' => Money::of((string) $row->value),
            ])
            ->all());
    }

    /**
     * The customers whose first delivery was in the month.
     *
     * @return list<array{agent_id: int, region_id: ?int, actual: int}>
     */
    public function newCustomers(string $month): array
    {
        $regions = $this->regionsIn($month);

        return array_values((new DashboardCriteria($month))->ofMonth()->applyPeriod(Customer::query(), 'customers.first_delivery_at')
            ->toBase()
            ->groupBy('agent_id', 'governorate_id')
            ->select(['agent_id', 'governorate_id'])
            ->selectRaw('COUNT(*) AS customers')
            ->get()
            ->map(fn (object $row): array => [
                'agent_id' => (int) $row->agent_id,
                'region_id' => $regions[$row->governorate_id] ?? null,
                'actual' => (int) $row->customers,
            ])
            ->all());
    }

    /**
     * The value of each item delivered in the month, less the returns accepted
     * since.
     *
     * @return array<int, Money> By the item's id.
     */
    public function itemSales(string $month): array
    {
        return $this->deliveries($month)
            ->join('delivery_lines', 'delivery_lines.delivery_id', '=', 'deliveries.id')
            ->join('batches', 'batches.id', '=', 'delivery_lines.batch_id')
            ->toBase()
            ->groupBy('batches.item_id')
            ->select('batches.item_id')
            ->selectRaw('SUM((delivery_lines.quantity - delivery_lines.returned_accepted) * delivery_lines.unit_price) AS value')
            ->pluck('value', 'item_id')
            ->map(fn (string $value): Money => Money::of($value))
            ->all();
    }

    /**
     * @return Builder<Delivery>
     */
    private function deliveries(string $month): Builder
    {
        $deliveries = Delivery::query()->where('deliveries.status', '!=', DeliveryStatus::Cancelled);

        return (new DashboardCriteria($month))->ofMonth()->applyPeriod($deliveries, 'deliveries.delivered_at');
    }

    /**
     * @return array<int, int> By the governorate's id.
     */
    private function regionsIn(string $month): array
    {
        return Governorate::query()->withRegionIn($month)->get()->pluck('region_in_month', 'id')->all();
    }

    /**
     * By the point's type, and its specialty where the row names one.
     *
     * @param  Collection<int, PlanRow>  $rows
     * @param  Builder<Visit>  $visits
     * @return array<int, int>
     */
    private function categoryVisits(Collection $rows, Builder $visits): array
    {
        $counts = (clone $visits)
            ->join('visit_points', 'visit_points.id', '=', 'visits.visit_point_id')
            ->toBase()
            ->groupBy('visit_points.type_id', 'visit_points.specialty_id')
            ->select(['visit_points.type_id', 'visit_points.specialty_id'])
            ->selectRaw('COUNT(*) AS visits')
            ->get();

        return $rows->mapWithKeys(fn (PlanRow $row): array => [$row->id => (int) $counts
            ->where('type_id', $row->visit_point_type_id)
            ->when($row->specialty_id !== null, fn ($counts) => $counts->where('specialty_id', $row->specialty_id))
            ->sum('visits'),
        ])->all();
    }

    /**
     * The visits each item was discussed in.
     *
     * @param  Builder<Visit>  $visits
     * @return array<int, int> By the item's id.
     */
    private function discussions(Builder $visits): array
    {
        return (clone $visits)
            ->join('visit_discussed_items', 'visit_discussed_items.visit_id', '=', 'visits.id')
            ->toBase()
            ->groupBy('visit_discussed_items.item_id')
            ->select('visit_discussed_items.item_id')
            ->selectRaw('COUNT(DISTINCT visits.id) AS visits')
            ->pluck('visits', 'item_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * What was handed out of each item.
     *
     * @param  Builder<Visit>  $visits
     * @return array<int, int> By the item's id.
     */
    private function samples(Builder $visits): array
    {
        return (clone $visits)
            ->join('visit_items', 'visit_items.visit_id', '=', 'visits.id')
            ->toBase()
            ->groupBy('visit_items.item_id')
            ->select('visit_items.item_id')
            ->selectRaw('SUM(visit_items.quantity) AS quantity')
            ->pluck('quantity', 'item_id')
            ->map(fn (mixed $quantity): int => (int) $quantity)
            ->all();
    }

    /**
     * @param  Collection<int, PlanRow>  $rows
     * @param  array<int, int|float>  $byItem
     * @return array<int, int|float>
     */
    private function byItem(Collection $rows, array $byItem): array
    {
        return $rows->mapWithKeys(fn (PlanRow $row): array => [$row->id => $byItem[$row->item_id] ?? 0])->all();
    }

    /**
     * @param  Collection<int, PlanRow>  $rows
     * @param  list<array{agent_id: int, region_id: ?int, actual: int|float, ...}>  $lines
     * @return array<int, int|float>
     */
    private function byAgentAndRegion(Collection $rows, array $lines): array
    {
        $actuals = [];

        foreach ($lines as $line) {
            $key = "{$line['agent_id']}:{$line['region_id']}";
            $actuals[$key] = round(($actuals[$key] ?? 0) + $line['actual'], 2);
        }

        return $rows->mapWithKeys(fn (PlanRow $row): array => [$row->id => $actuals["{$row->agent_id}:{$row->region_id}"] ?? 0])->all();
    }
}
