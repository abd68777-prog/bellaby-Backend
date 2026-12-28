<?php

namespace App\Actions;

use App\Enums\ErrorCode;
use App\Enums\ItemType;
use App\Enums\LocationType;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Exceptions\ApiException;
use App\Models\Batch;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockHold;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only writer of stock: every movement goes to the ledger and the balances
 * together. Only a representative's balance may go below zero.
 */
final readonly class StockLedger
{
    /**
     * @param  ?Location  $from  Null for stock that enters.
     * @param  ?Location  $to  Null for stock that leaves.
     * @param  ?CarbonInterface  $occurredAt  When it happened, if before now.
     *
     * @throws ApiException When the source lacks the stock or the target may not hold the item.
     */
    public function move(
        Batch $batch,
        ?Location $from,
        ?Location $to,
        int $quantity,
        StockMovementKind $kind,
        StockMovementRefType $refType,
        int $refId,
        User $by,
        ?CarbonInterface $occurredAt = null,
        ?int $reversesId = null,
    ): StockMovement {
        if ($quantity < 1 || ($from === null && $to === null)) {
            throw new InvalidArgumentException('A movement takes at least one unit from or to a place.');
        }

        // A reversal puts stock back where it was allowed to be.
        if ($to !== null && $reversesId === null) {
            $this->ensureMayHold($to->type, $batch->item->type);
        }

        return DB::transaction(function () use ($batch, $from, $to, $quantity, $kind, $refType, $refId, $by, $occurredAt, $reversesId): StockMovement {
            // Always in the same order, so two opposite movements cannot wait for each other.
            $places = array_values(array_filter([$from, $to]));
            usort($places, fn (Location $a, Location $b): int => $a->id <=> $b->id);
            $balances = [];

            foreach ($places as $place) {
                $balances[$place->id] = $this->lock($place, $batch);
            }

            if ($from !== null) {
                $this->ensureAvailable($from, $balances[$from->id], $quantity);
                $balances[$from->id]->decrement('on_hand', $quantity);
            }

            if ($to !== null) {
                $balances[$to->id]->increment('on_hand', $quantity);
            }

            return StockMovement::query()->create([
                'batch_id' => $batch->id,
                'from_location_id' => $from?->id,
                'to_location_id' => $to?->id,
                'quantity' => $quantity,
                'kind' => $kind,
                'ref_type' => $refType,
                'ref_id' => $refId,
                'reverses_id' => $reversesId,
                'user_id' => $by->id,
                'occurred_at' => $occurredAt ?? now(),
                'received_at' => now(),
            ]);
        });
    }

    /**
     * Sets stock aside where it is.
     *
     * @throws ApiException When the place lacks the stock.
     */
    public function hold(Location $location, Batch $batch, int $quantity, StockHoldKind $kind, StockMovementRefType $refType, int $refId): StockHold
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('A hold takes at least one unit.');
        }

        return DB::transaction(function () use ($location, $batch, $quantity, $kind, $refType, $refId): StockHold {
            $this->ensureAvailable($location, $this->lock($location, $batch), $quantity);

            return StockHold::query()->create([
                'location_id' => $location->id,
                'batch_id' => $batch->id,
                'kind' => $kind,
                'quantity' => $quantity,
                'ref_type' => $refType,
                'ref_id' => $refId,
                'held_at' => now(),
            ]);
        });
    }

    /**
     * Ends the holds of a record. Release before moving what was held.
     *
     * @param  ?CarbonInterface  $at  The `occurred_at` of the movement that follows: at any past
     *                                moment the stock is then either held or gone, never both.
     */
    public function release(StockMovementRefType $refType, int $refId, ?CarbonInterface $at = null): void
    {
        StockHold::query()->where(['ref_type' => $refType, 'ref_id' => $refId])->whereNull('released_at')->update(['released_at' => $at ?? now()]);
    }

    private function lock(Location $location, Batch $batch): StockBalance
    {
        $key = ['location_id' => $location->id, 'batch_id' => $batch->id];
        // Inserting over an existing row would share-lock it, and two such
        // shares deadlock on the lock below.
        if (! StockBalance::query()->where($key)->exists()) {
            StockBalance::query()->insertOrIgnore($key);
        }

        return StockBalance::query()->where($key)->lockForUpdate()->firstOrFail();
    }

    private function ensureAvailable(Location $location, StockBalance $balance, int $quantity): void
    {
        if ($location->type === LocationType::Rep) {
            return;
        }

        // A locking read: a plain one would see the holds as they were when
        // the transaction began, and miss one committed since.
        $held = (int) StockHold::query()
            ->where(['location_id' => $location->id, 'batch_id' => $balance->batch_id])
            ->whereNull('released_at')
            ->lockForUpdate()
            ->sum('quantity');

        if ($balance->on_hand - $held < $quantity) {
            throw new ApiException(ErrorCode::InsufficientStock);
        }
    }

    /**
     * A warehouse holds everything, an agent products, a representative samples
     * and promotional material.
     */
    private function ensureMayHold(LocationType $place, ItemType $item): void
    {
        $allowed = match ($place) {
            LocationType::Warehouse => true,
            LocationType::Agent => $item === ItemType::Product,
            LocationType::Rep => $item !== ItemType::Product,
        };

        if (! $allowed) {
            throw new ApiException(ErrorCode::ItemTypeNotAllowedHere);
        }
    }
}
