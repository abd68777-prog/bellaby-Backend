<?php

namespace App\Support\Recalls;

use App\Enums\DeliveryStatus;
use App\Enums\ReturnStatus;
use App\Enums\StockHoldKind;
use App\Models\Agent;
use App\Models\Batch;
use App\Models\CustomerReturn;
use App\Models\Delivery;
use App\Models\Location;
use App\Models\User;
use App\Models\VisitItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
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

    /**
     * Who received units of the batch, a line per delivery. Cancelled ones
     * never reached anyone.
     *
     * @return list<array{customer_id: int, customer_name: string, phone: string, agent: Agent, quantity: int, delivered_at: CarbonImmutable}>
     */
    public function customerDeliveries(Batch $batch): array
    {
        $deliveries = Delivery::query()
            ->where('status', '!=', DeliveryStatus::Cancelled)
            ->whereHas('lines', fn (Builder $lines) => $lines->where('batch_id', $batch->id))
            ->with(['customer', 'agent.governorates', 'lines' => fn (Relation $lines) => $lines->where('batch_id', $batch->id)])
            ->orderBy('delivered_at')
            ->orderBy('id')
            ->get();

        return $deliveries->map(fn (Delivery $delivery): array => [
            'customer_id' => $delivery->customer_id,
            'customer_name' => $delivery->customer->name,
            'phone' => $delivery->customer->phone,
            'agent' => $delivery->agent,
            'quantity' => (int) $delivery->lines->sum('quantity'),
            'delivered_at' => $delivery->delivered_at,
        ])->values()->all();
    }

    /**
     * Who handed the batch out on visits, the earliest first. It leaves the bag
     * when a visit ends; a rejected one counts too, since the goods went.
     *
     * @return list<array{rep: User, visit_point_name: string, quantity: int, at: CarbonImmutable, after_suspension: bool}>
     */
    public function visitDistributions(Batch $batch): array
    {
        return VisitItem::query()
            ->where('batch_id', $batch->id)
            ->whereHas('visit', fn (Builder $visit) => $visit->whereNotNull('ended_at'))
            ->with(['visit.rep', 'visit.visitPoint'])
            ->get()
            ->sortBy(fn (VisitItem $line): array => [$line->visit->ended_at, $line->id])
            ->map(fn (VisitItem $line): array => [
                'rep' => $line->visit->rep,
                'visit_point_name' => $line->visit->visitPoint->name,
                'quantity' => $line->quantity,
                'at' => CarbonImmutable::instance($line->visit->ended_at ?? $line->visit->started_at),
                'after_suspension' => $line->after_suspension,
            ])->values()->all();
    }

    /**
     * What customers handed back of the batch, whatever was decided.
     *
     * @return list<array{customer_id: int, customer_name: string, agent: Agent, quantity: int, status: ReturnStatus, at: CarbonImmutable}>
     */
    public function customerReturns(Batch $batch): array
    {
        $returns = CustomerReturn::query()
            ->whereRelation('line', 'batch_id', $batch->id)
            ->with(['line.delivery.customer', 'line.delivery.agent.governorates'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return $returns->map(fn (CustomerReturn $return): array => [
            'customer_id' => $return->line->delivery->customer_id,
            'customer_name' => $return->line->delivery->customer->name,
            'agent' => $return->line->delivery->agent,
            'quantity' => $return->quantity,
            'status' => $return->status,
            'at' => $return->created_at,
        ])->values()->all();
    }
}
