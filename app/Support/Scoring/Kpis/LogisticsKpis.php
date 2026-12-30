<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Kpi;
use App\Enums\LocationType;
use App\Enums\Responsibility;
use App\Enums\ReturnStatus;
use App\Enums\StockCountStatus;
use App\Enums\StockMovementKind;
use App\Support\BusinessCalendar;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The state of the warehouses, the same for everyone in logistics.
 */
final readonly class LogisticsKpis implements RoleKpis
{
    public function __construct(private BusinessCalendar $calendar) {}

    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        $counted = $this->counted($period);
        $days = DB::table('low_stock_days')
            ->whereBetween('date', [$period->firstDay, $period->lastFullDay])
            ->selectRaw('COUNT(*) AS recorded, COALESCE(SUM(items_count > 0), 0) AS low')
            ->first();
        $goods = $this->goods($period);

        return array_fill_keys($users->modelKeys(), [
            Kpi::CountAccuracy->value => Measure::without((int) $counted?->difference, (int) $counted?->expected),
            Kpi::ItemsAvailability->value => Measure::without((int) $days?->low, (int) $days?->recorded),
            Kpi::WarehouseDamage->value => Measure::without($this->damaged($period), $goods),
            Kpi::ExpiredInWarehouse->value => Measure::without($this->expired($period), $goods),
        ]);
    }

    /**
     * What the counts approved in the month expected on the warehouses'
     * shelves, and by how many units they were off either way.
     */
    private function counted(ScoringPeriod $period): ?object
    {
        return DB::table('stock_count_lines as line')
            ->join('stock_counts as count', 'count.id', 'line.stock_count_id')
            ->where('line.superseded', false)
            ->where('count.status', StockCountStatus::Approved)
            ->where('count.approved_at', '>=', $period->start)
            ->where('count.approved_at', '<', $period->end)
            ->whereIn('count.location_id', $this->warehouses())
            ->selectRaw('SUM(ABS(line.actual_qty - line.expected_qty)) AS difference, SUM(line.expected_qty) AS expected')
            ->first();
    }

    /**
     * What the warehouses held when the month began and what came into them
     * since, but not what was entered by mistake and reversed.
     */
    private function goods(ScoringPeriod $period): int
    {
        $row = $this->movements()
            ->where('m.occurred_at', '<', $period->end)
            ->selectRaw('SUM(IF(m.occurred_at < ?, m.quantity * (to_warehouse.id IS NOT NULL) - m.quantity * (from_warehouse.id IS NOT NULL), 0)) AS opening', [$period->start])
            ->selectRaw(
                'SUM(IF(m.occurred_at >= ? AND to_warehouse.id IS NOT NULL AND from_warehouse.id IS NULL AND m.kind != ?
                    AND NOT EXISTS (SELECT 1 FROM stock_movements AS reversal WHERE reversal.reverses_id = m.id), m.quantity, 0)) AS came_in',
                [$period->start, StockMovementKind::Reversal->value],
            )
            ->first();

        return (int) ($row->opening ?? 0) + (int) ($row->came_in ?? 0);
    }

    /**
     * What was found damaged, wherever it lay, and is the warehouse's fault.
     */
    private function damaged(ScoringPeriod $period): int
    {
        return (int) DB::table('damage_report_lines as line')
            ->join('damage_reports as report', 'report.id', 'line.damage_report_id')
            ->where('report.status', ReturnStatus::Damaged)
            ->where('report.responsibility', Responsibility::Warehouse)
            ->where('report.decided_at', '>=', $period->start)
            ->where('report.decided_at', '<', $period->end)
            ->sum('line.quantity');
    }

    /**
     * What the warehouses still held of each batch when its last day ended.
     */
    private function expired(ScoringPeriod $period): int
    {
        [$left, $ends] = [[], []];
        $movements = $this->movements()
            ->join('batches as batch', 'batch.id', 'm.batch_id')
            ->whereBetween('batch.expiry_date', [$period->firstDay, $period->lastFullDay])
            ->selectRaw('m.batch_id, batch.expiry_date, m.occurred_at')
            ->selectRaw('m.quantity * (to_warehouse.id IS NOT NULL) - m.quantity * (from_warehouse.id IS NOT NULL) AS quantity');

        foreach ($movements->cursor() as $movement) {
            $ends[$movement->expiry_date] ??= $this->calendar->endOfDay($movement->expiry_date)->format('Y-m-d H:i:s');

            if ($movement->occurred_at < $ends[$movement->expiry_date]) {
                $left[$movement->batch_id] = ($left[$movement->batch_id] ?? 0) + (int) $movement->quantity;
            }
        }

        return array_sum(array_filter($left, fn (int $quantity): bool => $quantity > 0));
    }

    /**
     * Those into or out of any warehouse.
     */
    private function movements(): Builder
    {
        return DB::table('stock_movements as m')
            ->leftJoin('locations as to_warehouse', fn ($join) => $join->on('to_warehouse.id', 'm.to_location_id')->where('to_warehouse.type', LocationType::Warehouse->value))
            ->leftJoin('locations as from_warehouse', fn ($join) => $join->on('from_warehouse.id', 'm.from_location_id')->where('from_warehouse.type', LocationType::Warehouse->value))
            ->where(fn (Builder $either) => $either->whereNotNull('to_warehouse.id')->orWhereNotNull('from_warehouse.id'));
    }

    private function warehouses(): Builder
    {
        return DB::table('locations')->select('id')->where('type', LocationType::Warehouse);
    }
}
