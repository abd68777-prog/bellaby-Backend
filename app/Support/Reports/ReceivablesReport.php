<?php

namespace App\Support\Reports;

use App\Enums\ReportColumnType;
use App\Models\Agent;
use App\Models\Delivery;
use App\Models\User;
use App\Support\Money;
use App\Support\Receivables;
use Illuminate\Database\Eloquent\Builder;

/**
 * What each agent's customers owed and paid, with the figures of
 * `GET /receivables`: the period goes by the expected payment date.
 */
final readonly class ReceivablesReport implements Report
{
    public function __construct(private Receivables $receivables) {}

    public function key(): string
    {
        return 'receivables';
    }

    public function title(): string
    {
        return 'المستحقات والتحصيل';
    }

    public function filters(): array
    {
        return ['from', 'to', 'agent_id'];
    }

    public function permissions(): array
    {
        return ['receivables.view', 'deliveries.collect'];
    }

    public function run(User $viewer, ReportCriteria $criteria): ReportResult
    {
        $deliveries = Delivery::query()
            ->visibleTo($viewer)
            ->when($criteria->agentId !== null, fn (Builder $query) => $query->where('deliveries.agent_id', $criteria->agentId));
        $figures = $this->receivables->byAgent($deliveries, $criteria->from ?? Receivables::FIRST_DAY, $criteria->to ?? Receivables::LAST_DAY);

        $rows = Agent::query()->orderBy('name')->orderBy('id')->findMany(array_keys($figures))
            ->map(fn (Agent $agent): array => [
                'agent' => $agent->name,
                'due_value' => $figures[$agent->id]['due_value'],
                'paid_value' => $figures[$agent->id]['paid_value'],
                'collection_rate_pct' => $this->receivables->rate($figures[$agent->id]['paid_value'], $figures[$agent->id]['due_value']),
                'overdue_value' => $figures[$agent->id]['overdue_value'],
                'overdue_deliveries' => $figures[$agent->id]['overdue_deliveries'],
            ])
            ->all();
        $due = Money::sum(array_column($rows, 'due_value'));
        $paid = Money::sum(array_column($rows, 'paid_value'));

        return new ReportResult(
            $this->key(),
            $this->title(),
            $criteria->periodLabel(),
            [
                new ReportColumn('agent', 'الوكيل'),
                new ReportColumn('due_value', 'المستحق', ReportColumnType::Money),
                new ReportColumn('paid_value', 'المدفوع', ReportColumnType::Money),
                new ReportColumn('collection_rate_pct', 'نسبة التحصيل %', ReportColumnType::Number),
                new ReportColumn('overdue_value', 'المتأخر اليوم', ReportColumnType::Money),
                new ReportColumn('overdue_deliveries', 'التسليمات المتأخرة اليوم', ReportColumnType::Integer),
            ],
            array_values($rows),
            [
                'due_value' => $due,
                'paid_value' => $paid,
                'collection_rate_pct' => $this->receivables->rate($paid, $due),
                'overdue_value' => Money::sum(array_column($rows, 'overdue_value')),
                'overdue_deliveries' => array_sum(array_column($rows, 'overdue_deliveries')),
            ],
        );
    }
}
