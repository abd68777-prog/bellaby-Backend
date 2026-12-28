<?php

namespace App\Support\Recalls;

use App\Enums\StockHoldKind;
use App\Models\Batch;
use App\Models\Location;
use Illuminate\Support\Facades\DB;

/**
 * Where the units of a batch are.
 */
final class RecallTrace
{
    /**
     * A place's `in_transit` is what left it and was not confirmed, and its
     * `on_hand` the rest of what it has, so that no unit counts twice.
     *
     * @return list<array{location: Location, on_hand: int, in_transit: int}>
     */
    public function holders(Batch $batch): array
    {
        $inTransit = DB::table('stock_holds')
            ->where('batch_id', $batch->id)
            ->where('kind', StockHoldKind::InTransit->value)
            ->whereNull('released_at')
            ->groupBy('location_id')
            ->selectRaw('location_id, SUM(quantity) AS quantity')
            ->pluck('quantity', 'location_id');

        $balances = DB::table('stock_balances')
            ->where('batch_id', $batch->id)
            ->where('on_hand', '>', 0)
            ->orderBy('location_id')
            ->pluck('on_hand', 'location_id');

        $locations = Location::query()->with(['user', 'agent'])->findMany($balances->keys())->keyBy('id');

        return $balances->map(fn (mixed $onHand, int $locationId): array => [
            'location' => $locations[$locationId],
            'on_hand' => (int) $onHand - (int) ($inTransit[$locationId] ?? 0),
            'in_transit' => (int) ($inTransit[$locationId] ?? 0),
        ])->values()->all();
    }
}
