<?php

namespace App\Support\Reports;

use App\Enums\DeliveryStatus;
use App\Enums\ReportColumnType;
use App\Models\Delivery;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * What each agent handed to customers of each item, by the day of delivery.
 * Cancelled deliveries never happened; written off ones did.
 */
final readonly class AgentSalesReport implements Report
{
    public function key(): string
    {
        return 'agent-sales';
    }

    public function title(): string
    {
        return 'مبيعات الوكلاء';
    }

    public function filters(): array
    {
        return ['from', 'to', 'agent_id', 'governorate_id'];
    }

    public function permissions(): array
    {
        return ['deliveries.view', 'deliveries.create'];
    }

    public function run(User $viewer, ReportCriteria $criteria): ReportResult
    {
        $deliveries = Delivery::query()
            ->visibleTo($viewer)
            ->where('deliveries.status', '!=', DeliveryStatus::Cancelled)
            ->when($criteria->agentId !== null, fn (Builder $query) => $query->where('deliveries.agent_id', $criteria->agentId))
            ->when($criteria->governorateId !== null, fn (Builder $query) => $query->whereRelation('customer', 'governorate_id', $criteria->governorateId));

        $rows = $criteria->applyPeriod($deliveries, 'deliveries.delivered_at')
            ->join('agents', 'agents.id', '=', 'deliveries.agent_id')
            ->join('delivery_lines', 'delivery_lines.delivery_id', '=', 'deliveries.id')
            ->join('batches', 'batches.id', '=', 'delivery_lines.batch_id')
            ->join('items', 'items.id', '=', 'batches.item_id')
            ->toBase()
            ->groupBy('agents.id', 'agents.name', 'items.id', 'items.name')
            ->orderBy('agents.name')
            ->orderBy('agents.id')
            ->orderBy('items.name')
            ->orderBy('items.id')
            ->select(['agents.name as agent', 'items.name as item'])
            ->selectRaw('SUM(delivery_lines.quantity) AS quantity')
            ->selectRaw('SUM(delivery_lines.returned_accepted) AS returned')
            ->selectRaw('SUM((delivery_lines.quantity - delivery_lines.returned_accepted) * delivery_lines.unit_price) AS value')
            ->get()
            ->map(fn (object $row): array => [
                'agent' => $row->agent,
                'item' => $row->item,
                'quantity' => (int) $row->quantity,
                'returned' => (int) $row->returned,
                'value' => Money::of((string) $row->value),
            ])
            ->all();

        return new ReportResult(
            $this->key(),
            $this->title(),
            $criteria->periodLabel(),
            [
                new ReportColumn('agent', 'الوكيل'),
                new ReportColumn('item', 'الصنف'),
                new ReportColumn('quantity', 'الكمية المسلّمة', ReportColumnType::Integer),
                new ReportColumn('returned', 'المرتجع المقبول', ReportColumnType::Integer),
                new ReportColumn('value', 'القيمة بعد المرتجع', ReportColumnType::Money),
            ],
            array_values($rows),
            [
                'quantity' => array_sum(array_column($rows, 'quantity')),
                'returned' => array_sum(array_column($rows, 'returned')),
                'value' => Money::sum(array_column($rows, 'value')),
            ],
        );
    }
}
