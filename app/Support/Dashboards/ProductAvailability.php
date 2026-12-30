<?php

namespace App\Support\Dashboards;

use App\Enums\BatchStatus;
use App\Enums\ItemType;
use App\Models\Item;
use App\Support\BusinessCalendar;
use App\Support\Stock\Balances;
use Illuminate\Support\Facades\DB;

/**
 * How many of the active products the active agents of a governorate have in
 * stock and may sell: a batch that expired or is suspended does not count. A
 * month gone by is judged on its last day; what is active or suspended is as
 * of now.
 */
final readonly class ProductAvailability
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * What a governorate can have at most.
     */
    public function products(): int
    {
        return Item::query()->where('type', ItemType::Product)->where('is_active', true)->count();
    }

    /**
     * @return array<int, int> By the governorate's id.
     */
    public function byGovernorate(DashboardCriteria $criteria): array
    {
        $isPast = $criteria->month < $this->calendar->currentMonth();
        // Balances include the moment itself, and the month ends before the next one.
        $at = $isPast ? $this->calendar->endOfMonth($criteria->month)->subSecond() : null;

        return DB::query()
            ->fromSub(Balances::query($at), 's')
            ->join('locations', 'locations.id', '=', 's.location_id')
            ->join('agents', 'agents.id', '=', 'locations.agent_id')
            ->join('agent_governorate', 'agent_governorate.agent_id', '=', 'agents.id')
            ->join('batches', 'batches.id', '=', 's.batch_id')
            ->join('items', 'items.id', '=', 's.item_id')
            ->where('agents.is_active', true)
            ->where('items.type', ItemType::Product)
            ->where('items.is_active', true)
            ->where('batches.status', '!=', BatchStatus::Suspended)
            ->where('s.quantity', '>', 0)
            ->where('s.expiry_date', '>=', $isPast ? $criteria->lastDay() : $this->calendar->today())
            ->groupBy('agent_governorate.governorate_id')
            ->selectRaw('agent_governorate.governorate_id, COUNT(DISTINCT s.item_id) AS available')
            ->pluck('available', 'governorate_id')
            ->map(fn (mixed $available): int => (int) $available)
            ->all();
    }
}
