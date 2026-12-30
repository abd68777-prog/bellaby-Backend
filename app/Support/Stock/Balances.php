<?php

namespace App\Support\Stock;

use App\Enums\StockHoldKind;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What each place holds of each batch, now or at a past moment.
 */
final class Balances
{
    /**
     * Columns: `location_id`, `batch_id`, `item_id`, `expiry_date`,
     * `in_transit_out`, `held_for_damage` and `quantity`, which is what is
     * available: on hand less both holds.
     */
    public static function query(?CarbonInterface $at = null): Builder
    {
        $holds = DB::table('stock_holds')
            ->selectRaw('location_id, batch_id')
            ->selectRaw('SUM(IF(kind = ?, quantity, 0)) AS in_transit_out', [StockHoldKind::InTransit->value])
            ->selectRaw('SUM(IF(kind = ?, quantity, 0)) AS held_for_damage', [StockHoldKind::Damage->value])
            ->when(
                $at === null,
                fn (Builder $query) => $query->whereNull('released_at'),
                fn (Builder $query) => $query->where('held_at', '<=', $at)
                    ->where(fn (Builder $open) => $open->whereNull('released_at')->orWhere('released_at', '>', $at)),
            )
            ->groupBy('location_id', 'batch_id');

        return DB::query()
            ->fromSub($at === null ? DB::table('stock_balances')->select('location_id', 'batch_id', 'on_hand') : self::onHandAt($at), 'l')
            ->leftJoinSub($holds, 'h', fn ($join) => $join->on('h.location_id', 'l.location_id')->on('h.batch_id', 'l.batch_id'))
            ->join('batches as b', 'b.id', 'l.batch_id')
            ->selectRaw('l.location_id, l.batch_id, b.item_id, b.expiry_date')
            ->selectRaw('COALESCE(h.in_transit_out, 0) AS in_transit_out, COALESCE(h.held_for_damage, 0) AS held_for_damage')
            ->selectRaw('l.on_hand - COALESCE(h.in_transit_out, 0) - COALESCE(h.held_for_damage, 0) AS quantity');
    }

    /**
     * What is available of batches that expire by a day, those that have
     * expired already included: that stock is the most urgent of all.
     *
     * @param  string  $day  Y-m-d, included.
     */
    public static function expiringBy(string $day): Builder
    {
        return DB::query()
            ->fromSub(self::query(), 's')
            ->where('s.quantity', '>', 0)
            ->where('s.expiry_date', '<=', $day);
    }

    /**
     * The ledger added up to a moment.
     */
    private static function onHandAt(CarbonInterface $at): Builder
    {
        $side = fn (string $column, string $quantity): Builder => DB::table('stock_movements')
            ->selectRaw("{$column} AS location_id, batch_id, {$quantity} AS quantity")
            ->whereNotNull($column)
            ->where('occurred_at', '<=', $at);

        return DB::query()
            ->fromSub($side('to_location_id', 'quantity')->unionAll($side('from_location_id', '-quantity')), 'm')
            ->selectRaw('location_id, batch_id, SUM(quantity) AS on_hand')
            ->groupBy('location_id', 'batch_id');
    }
}
