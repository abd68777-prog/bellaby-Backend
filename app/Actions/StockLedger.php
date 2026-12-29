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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
     * @param  bool  $consumesHold  The record's hold on this batch at the source ends with the movement.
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
        bool $consumesHold = false,
    ): StockMovement {
        if ($quantity < 1 || ($from === null && $to === null)) {
            throw new InvalidArgumentException('A movement takes at least one unit from or to a place.');
        }

        // A reversal puts stock back where it was allowed to be.
        if ($to !== null && $reversesId === null) {
            $this->ensureMayHold($to->type, $batch->item->type);
        }

        return DB::transaction(function () use ($batch, $from, $to, $quantity, $kind, $refType, $refId, $by, $occurredAt, $reversesId, $consumesHold): StockMovement {
            // Always in the same order, so two opposite movements cannot wait for each other.
            $places = array_values(array_filter([$from, $to]));
            usort($places, fn (Location $a, Location $b): int => $a->id <=> $b->id);
            $balances = [];

            foreach ($places as $place) {
                $balances[$place->id] = $this->lock($place, $batch);
            }

            $at = $occurredAt ?? now();

            if ($from !== null && $consumesHold) {
                // The same instant, so the stock is never both held and gone.
                $this->endHold(
                    $this->openHolds($refType, $refId)->where(['location_id' => $from->id, 'batch_id' => $batch->id])->get(),
                    $balances[$from->id],
                    $at,
                );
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
                'occurred_at' => $at,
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
            $balance = $this->lock($location, $batch);
            $this->ensureAvailable($location, $balance, $quantity);
            $balance->increment('held', $quantity);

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
     * Ends the holds of a record. To move what was held, pass `consumesHold` to
     * `move()` instead. Call it with the record locked, in a transaction that
     * began after its holds were made.
     *
     * @param  ?CarbonInterface  $at  The `occurred_at` of a movement that follows.
     * @param  ?int  $batchId  Only the holds on this batch, for a writer that
     *                         goes through several in their order.
     */
    public function release(StockMovementRefType $refType, int $refId, ?CarbonInterface $at = null, ?int $batchId = null): void
    {
        DB::transaction(function () use ($refType, $refId, $at, $batchId): void {
            // Not a locking read: it would lock the gap beside the record's
            // holds, where the next record inserts its own.
            $holds = $this->openHolds($refType, $refId)
                ->when($batchId !== null, fn (Builder $query) => $query->where('batch_id', $batchId))
                ->orderBy('batch_id')->orderBy('location_id')->get();

            foreach ($holds->groupBy(fn (StockHold $hold): string => "{$hold->batch_id}:{$hold->location_id}") as $together) {
                $balance = StockBalance::query()
                    ->where(['location_id' => $together[0]->location_id, 'batch_id' => $together[0]->batch_id])
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->endHold($together, $balance, $at ?? now());
            }
        });
    }

    /**
     * @return Builder<StockHold>
     */
    private function openHolds(StockMovementRefType $refType, int $refId): Builder
    {
        return StockHold::query()->where(['ref_type' => $refType, 'ref_id' => $refId])->whereNull('released_at');
    }

    /**
     * @param  Collection<int, StockHold>  $holds  Of one place and batch.
     * @param  StockBalance  $balance  Theirs, locked.
     */
    private function endHold(Collection $holds, StockBalance $balance, CarbonInterface $at): void
    {
        foreach ($holds as $hold) {
            // By its key, which locks that row alone. One released meanwhile
            // is not counted twice.
            if (StockHold::query()->whereKey($hold->id)->whereNull('released_at')->update(['released_at' => $at]) === 1) {
                $balance->decrement('held', $hold->quantity);
            }
        }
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

        // Read with the balance's lock, so it counts every hold committed since.
        if ($balance->on_hand - $balance->held < $quantity) {
            throw new ApiException(ErrorCode::InsufficientStock);
        }
    }

    private function ensureMayHold(LocationType $place, ItemType $item): void
    {
        if (! $place->holds($item)) {
            throw new ApiException(ErrorCode::ItemTypeNotAllowedHere);
        }
    }
}
