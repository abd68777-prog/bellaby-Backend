<?php

namespace App\Actions;

use App\Enums\BatchStatus;
use App\Enums\DiscrepancySource;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockDiscrepancy;
use App\Models\UnitCost;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitItem;
use App\Support\BusinessCalendar;

/**
 * Takes what was handed out on a visit from the representative's bag, when the
 * visit ends. Call it once for a visit, in a transaction.
 *
 * The goods left their hands already, so nothing refuses it: a suspended batch
 * is marked, and a balance that goes below zero is recorded as a difference.
 */
final readonly class FinishVisit
{
    public function __construct(
        private StockLedger $ledger,
        private BusinessCalendar $calendar,
        private RaiseFlag $flags,
    ) {}

    public function handle(User $rep, Visit $visit): void
    {
        $lines = $visit->items()->with('batch.item')->orderBy('batch_id')->get();

        if ($lines->isEmpty()) {
            return;
        }

        $bag = $rep->stockLocation()->firstOrFail();
        $endedAt = $visit->ended_at ?? $visit->started_at;
        $date = $this->calendar->dateOf($endedAt);

        foreach ($lines as $line) {
            $batch = $line->batch;
            $this->ledger->move($batch, $bag, null, $line->quantity, StockMovementKind::VisitDistribution, StockMovementRefType::Visit, $visit->id, $rep, $endedAt);

            $line->update([
                'unit_cost' => UnitCost::query()->where('item_id', $line->item_id)->where('starts_on', '<=', $date)->orderByDesc('starts_on')->value('amount'),
                'after_suspension' => $batch->status === BatchStatus::Suspended && $batch->suspended_at !== null && $batch->suspended_at <= $endedAt,
            ]);

            $this->recordShortfall($rep, $bag, $visit, $line);
        }
    }

    private function recordShortfall(User $rep, Location $bag, Visit $visit, VisitItem $line): void
    {
        // The movement holds the balance's lock.
        $balance = StockBalance::query()->where(['location_id' => $bag->id, 'batch_id' => $line->batch_id])->lockForUpdate()->firstOrFail();
        $left = $balance->on_hand - $balance->held;

        if ($left >= 0) {
            return;
        }

        $expected = max(0, $left + $line->quantity);
        $discrepancy = StockDiscrepancy::query()->create([
            'location_id' => $bag->id,
            'item_id' => $line->item_id,
            'batch_id' => $line->batch_id,
            'expected' => $expected,
            'actual' => $line->quantity,
            'source' => DiscrepancySource::OfflineConflict,
            'ref_type' => StockMovementRefType::Visit->value,
            'ref_id' => $visit->id,
        ]);

        $flag = $this->flags->handle($rep, FlagType::StockDiscrepancy, FlagRefType::StockDiscrepancy, $discrepancy->id, [
            'item' => $line->batch->item->name,
            'batch_no' => $line->batch->batch_no,
            'expected' => $expected,
            'actual' => $line->quantity,
            'difference' => $line->quantity - $expected,
            'source' => 'SYNC',
        ]);
        $discrepancy->update(['flag_id' => $flag->id]);
    }
}
