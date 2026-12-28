<?php

namespace App\Support\Stock;

use App\Enums\ItemType;
use App\Enums\LocationType;
use App\Enums\SettingGroup;
use App\Enums\StockMovementKind;
use App\Http\Resources\BatchRefResource;
use App\Http\Resources\ItemRefResource;
use App\Http\Resources\LocationRefResource;
use App\Models\Batch;
use App\Models\Item;
use App\Models\Location;
use App\Models\Setting;
use App\Support\BusinessCalendar;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns rows of `Balances` into the contract's `BalanceLine`.
 */
final readonly class BalanceLines
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * @param  Collection<int, \stdClass>  $rows  With a null `batch_id` when grouped by item.
     * @param  bool  $withDistributed  Adds what representatives gave out this month.
     * @return list<array<string, mixed>>
     */
    public function of(Collection $rows, bool $withDistributed = false): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $locations = Location::query()->with(['user', 'agent'])->findMany($rows->pluck('location_id')->unique())->keyBy('id');
        $items = Item::query()->findMany($rows->pluck('item_id')->unique())->keyBy('id');
        $batches = Batch::query()->findMany($rows->pluck('batch_id')->filter()->unique())->keyBy('id');
        $distributed = $withDistributed ? $this->distributed($rows) : [];
        $lowBalance = (int) Setting::valuesOf(SettingGroup::General)['low_rep_sample_balance'];
        $lines = [];

        foreach ($rows as $row) {
            $location = $locations[$row->location_id];
            $item = $items[$row->item_id];
            $isRep = $location->type === LocationType::Rep;
            $quantity = (int) $row->quantity;

            $lines[] = [
                'location' => new LocationRefResource($location),
                'item' => new ItemRefResource($item),
                'batch' => $row->batch_id === null ? null : new BatchRefResource($batches[$row->batch_id]),
                'quantity' => $quantity,
                'in_transit_out' => (int) $row->in_transit_out,
                'held_for_damage' => (int) $row->held_for_damage,
                'distributed_this_month' => $withDistributed && $isRep
                    ? ($distributed[$row->location_id][$row->batch_id === null ? "item{$row->item_id}" : "batch{$row->batch_id}"] ?? 0)
                    : null,
                'is_low' => $isRep && $item->type === ItemType::Sample ? $quantity <= $lowBalance : null,
            ];
        }

        return $lines;
    }

    /**
     * What visits of this month gave out, by place and then by batch and item.
     * A reversed movement does not count: that is how a rejected visit drops out.
     *
     * @param  Collection<int, \stdClass>  $rows
     * @return array<int, array<string, int>>
     */
    private function distributed(Collection $rows): array
    {
        $month = $this->calendar->currentMonth();

        $given = DB::table('stock_movements as m')
            ->join('batches as b', 'b.id', 'm.batch_id')
            ->where('m.kind', StockMovementKind::VisitDistribution->value)
            ->whereIn('m.from_location_id', $rows->pluck('location_id')->unique()->all())
            ->where('m.occurred_at', '>=', $this->calendar->startOfMonth($month))
            ->where('m.occurred_at', '<', $this->calendar->endOfMonth($month))
            ->whereNotExists(fn ($query) => $query->from('stock_movements as r')->whereColumn('r.reverses_id', 'm.id'))
            ->groupBy('m.from_location_id', 'm.batch_id', 'b.item_id')
            ->selectRaw('m.from_location_id AS location_id, m.batch_id, b.item_id, SUM(m.quantity) AS total')
            ->get();

        $totals = [];

        foreach ($given as $row) {
            foreach (["batch{$row->batch_id}", "item{$row->item_id}"] as $key) {
                $totals[$row->location_id][$key] = ($totals[$row->location_id][$key] ?? 0) + (int) $row->total;
            }
        }

        return $totals;
    }
}
