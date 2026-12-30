<?php

namespace App\Support\Dashboards;

use App\Auth\DataScope;
use App\Models\Delivery;
use App\Models\Governorate;
use App\Models\Region;
use App\Models\User;
use App\Support\Money;
use App\Support\Receivables;

/**
 * How well each governorate is covered in a month.
 */
final readonly class Coverage
{
    public function __construct(
        private CustomerActivity $activity,
        private VisitedPoints $visitedPoints,
        private ProductAvailability $products,
        private Receivables $receivables,
    ) {}

    /**
     * The totals divide the sums, and do not average the percentages.
     *
     * @return array{data: list<array<string, mixed>>, totals: array<string, float>}
     */
    public function of(User $viewer, string $month): array
    {
        $criteria = new DashboardCriteria($month);
        $query = Governorate::query()->withRegionIn($month)->orderBy('id');
        DataScope::of($viewer)->limitByGovernorate($query, 'governorates.id');
        $governorates = $query->get();
        $regions = Region::query()->findMany($governorates->pluck('region_in_month'))->keyBy('id');

        $deliveries = Delivery::query()->visibleTo($viewer);
        $activity = $this->activity->byGovernorate($deliveries, $criteria);
        $visited = $this->visitedPoints->byGovernorate($viewer, $criteria->ofMonth());
        $available = $this->products->byGovernorate($criteria);
        $products = $this->products->products();
        $owed = $this->receivables->byGovernorate($deliveries, $criteria->firstDay(), $criteria->lastDay());

        $figures = $governorates->mapWithKeys(fn (Governorate $governorate): array => [$governorate->id => [
            'active' => $activity[$governorate->id]['active'] ?? 0,
            'returning' => $activity[$governorate->id]['returning'] ?? 0,
            'visited' => $visited[$governorate->id]['visited'] ?? 0,
            'points' => $visited[$governorate->id]['points'] ?? 0,
            'available' => $available[$governorate->id] ?? 0,
            'products' => $products,
            'paid' => $owed[$governorate->id]['paid_value'] ?? Money::of(0),
            'due' => $owed[$governorate->id]['due_value'] ?? Money::of(0),
        ]])->all();
        $sum = fn (string $key): int => (int) array_sum(array_column($figures, $key));

        return [
            'data' => array_values($governorates->map(fn (Governorate $governorate): array => [
                'governorate' => $governorate->only(['id', 'name']),
                'region' => $regions[$governorate->region_in_month]->only(['id', 'name', 'class']),
                'active_customers' => $figures[$governorate->id]['active'],
                ...$this->rates($figures[$governorate->id]),
            ])->all()),
            'totals' => $this->rates([
                'active' => $sum('active'),
                'returning' => $sum('returning'),
                'visited' => $sum('visited'),
                'points' => $sum('points'),
                'available' => $sum('available'),
                'products' => $sum('products'),
                'paid' => Money::sum(array_column($figures, 'paid')),
                'due' => Money::sum(array_column($figures, 'due')),
            ]),
        ];
    }

    /**
     * @param  array{active: int, returning: int, visited: int, points: int, available: int, products: int, paid: Money, due: Money}  $figures
     * @return array{visited_points_pct: float, products_available_pct: float, reorder_rate_pct: float, collection_rate_pct: float}
     */
    private function rates(array $figures): array
    {
        return [
            'visited_points_pct' => Percentage::of($figures['visited'], $figures['points']),
            'products_available_pct' => Percentage::of($figures['available'], $figures['products']),
            'reorder_rate_pct' => Percentage::of($figures['returning'], $figures['active']),
            'collection_rate_pct' => $this->receivables->rate($figures['paid'], $figures['due']),
        ];
    }
}
