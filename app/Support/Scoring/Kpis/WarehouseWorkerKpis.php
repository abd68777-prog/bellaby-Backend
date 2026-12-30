<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Kpi;
use App\Models\StockCountLine;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Collection;

final readonly class WarehouseWorkerKpis implements RoleKpis
{
    /**
     * A line sent back to be counted again is a superseded one.
     */
    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        $lines = StockCountLine::query()
            ->where('counted_at', '>=', $period->start)
            ->where('counted_at', '<', $period->end)
            ->toBase()
            ->groupBy('counted_by')
            ->selectRaw('counted_by, COUNT(*) AS counted, SUM(superseded) AS sent_back')
            ->get()
            ->keyBy('counted_by');
        $measures = [];

        foreach ($users->modelKeys() as $id) {
            $measures[$id] = [
                Kpi::OperationsAccuracy->value => Measure::without((int) ($lines[$id]->sent_back ?? 0), (int) ($lines[$id]->counted ?? 0)),
            ];
        }

        return $measures;
    }
}
