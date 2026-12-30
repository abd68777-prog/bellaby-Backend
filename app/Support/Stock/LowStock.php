<?php

namespace App\Support\Stock;

use App\Enums\LocationType;
use App\Http\Resources\ItemRefResource;
use App\Models\Item;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The active items of which the warehouses together have less available than
 * the item's minimum: the contract's `LowStockAlert`.
 */
final readonly class LowStock
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * How many there are, now or at a past moment, without working out since
     * when. The minimums are always today's.
     */
    public function count(?CarbonInterface $at = null): int
    {
        return $this->below($this->totals($at))->count();
    }

    /**
     * @return list<array{item: ItemRefResource, warehouse_quantity: int, min_stock: ?int, since: string}>
     */
    public function alerts(): array
    {
        $totals = $this->totals();
        $low = $this->below($totals);

        if ($low->isEmpty()) {
            return [];
        }

        $changes = $this->changes($low->modelKeys());

        return $low->map(fn (Item $item): array => [
            'item' => new ItemRefResource($item),
            'warehouse_quantity' => (int) ($totals[$item->id] ?? 0),
            'min_stock' => $item->min_stock,
            'since' => $this->since($item, $changes->get($item->id, collect())),
        ])->values()->all();
    }

    /**
     * What is available in all the warehouses, by item.
     *
     * @return Collection<array-key, mixed>
     */
    private function totals(?CarbonInterface $at = null): Collection
    {
        return DB::query()
            ->fromSub(Balances::query($at), 's')
            ->whereIn('s.location_id', $this->warehouses())
            ->groupBy('s.item_id')
            ->selectRaw('s.item_id, SUM(s.quantity) AS total')
            ->pluck('total', 'item_id');
    }

    /**
     * @param  Collection<array-key, mixed>  $totals
     * @return EloquentCollection<int, Item>
     */
    private function below(Collection $totals): EloquentCollection
    {
        return Item::query()
            ->where('is_active', true)
            ->where('min_stock', '>', 0)
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->filter(fn (Item $item): bool => (int) ($totals[$item->id] ?? 0) < $item->min_stock);
    }

    /**
     * The day the available quantity last fell below the minimum, or the day
     * the item was added if it never reached it.
     *
     * @param  Collection<int, \stdClass>  $changes  Ordered by `at`.
     */
    private function since(Item $item, Collection $changes): string
    {
        $since = $item->created_at;
        $available = 0;

        // Changes of one moment count together: a receipt releases and moves at once.
        foreach ($changes->groupBy('at') as $at => $together) {
            $before = $available;
            $available += (int) $together->sum('quantity');

            if ($before >= $item->min_stock && $available < $item->min_stock) {
                $since = CarbonImmutable::parse($at, 'UTC');
            }
        }

        return $this->calendar->dateOf($since ?? CarbonImmutable::now());
    }

    /**
     * What changed the warehouses' available quantity, by item.
     *
     * @param  array<int, mixed>  $itemIds
     * @return Collection<int|string, Collection<int, \stdClass>>
     */
    private function changes(array $itemIds): Collection
    {
        $of = fn (string $table, string $location, string $time, string $quantity): Builder => DB::table("{$table} as c")
            ->join('batches as b', 'b.id', 'c.batch_id')
            ->whereIn('b.item_id', $itemIds)
            ->whereIn("c.{$location}", $this->warehouses())
            ->whereNotNull("c.{$time}")
            ->selectRaw("b.item_id, c.{$time} AS at, {$quantity} AS quantity");

        return $of('stock_movements', 'to_location_id', 'occurred_at', 'c.quantity')
            ->unionAll($of('stock_movements', 'from_location_id', 'occurred_at', '-c.quantity'))
            ->unionAll($of('stock_holds', 'location_id', 'held_at', '-c.quantity'))
            ->unionAll($of('stock_holds', 'location_id', 'released_at', 'c.quantity'))
            ->orderBy('at')
            ->get()
            ->groupBy('item_id');
    }

    private function warehouses(): Builder
    {
        return DB::table('locations')->select('id')->where('type', LocationType::Warehouse->value);
    }
}
