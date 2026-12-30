<?php

namespace App\Support;

use App\Enums\DeliveryStatus;
use App\Enums\SettingGroup;
use App\Models\Delivery;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * What customers owe. A period goes by the expected payment date: of what fell
 * due in it, how much was paid. Cancelled deliveries count nowhere; written
 * off ones were due and not paid.
 *
 * @phpstan-type Figures array{due_value: Money, paid_value: Money, unpaid_value: Money, overdue_value: Money, overdue_deliveries: int, due_soon_count: int}
 */
final readonly class Receivables
{
    /**
     * An open end of a period reaches as far as the column does.
     */
    public const string FIRST_DAY = '1000-01-01';

    public const string LAST_DAY = '9999-12-31';

    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * One row per agent with deliveries in the query. What is unpaid, overdue
     * and due soon is as of today, whatever the period.
     *
     * @param  Builder<Delivery>  $deliveries  Already limited to what the viewer sees.
     * @return array<int, Figures>
     */
    public function byAgent(Builder $deliveries, string $from, string $to): array
    {
        return $this->byColumn(clone $deliveries, 'deliveries.agent_id', $from, $to);
    }

    /**
     * The same figures by the governorate of the customer.
     *
     * @param  Builder<Delivery>  $deliveries  Already limited to what the viewer sees.
     * @return array<int, Figures>
     */
    public function byGovernorate(Builder $deliveries, string $from, string $to): array
    {
        return $this->byColumn((clone $deliveries)->join('customers', 'customers.id', '=', 'deliveries.customer_id'), 'customers.governorate_id', $from, $to);
    }

    /**
     * The same figures of all the deliveries together.
     *
     * @param  Builder<Delivery>  $deliveries  Already limited to what the viewer sees.
     * @return Figures
     */
    public function total(Builder $deliveries, string $from, string $to): array
    {
        return $this->figures($this->sums(clone $deliveries, $from, $to)->first() ?? new \stdClass);
    }

    public function rate(Money $paid, Money $due): float
    {
        return $due->toChartValue() > 0 ? round($paid->toChartValue() / $due->toChartValue() * 100, 2) : 0.0;
    }

    /**
     * @param  Builder<Delivery>  $deliveries
     * @return array<int, Figures>
     */
    private function byColumn(Builder $deliveries, string $column, string $from, string $to): array
    {
        return $this->sums($deliveries, $from, $to)
            ->groupBy($column)
            ->addSelect("{$column} as group_id")
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->group_id => $this->figures($row)])
            ->all();
    }

    /**
     * @param  Builder<Delivery>  $deliveries
     */
    private function sums(Builder $deliveries, string $from, string $to): QueryBuilder
    {
        $today = $this->calendar->today();
        $soon = CarbonImmutable::parse($today)->addDays((int) Setting::valuesOf(SettingGroup::General)['payment_alert_days_before'])->toDateString();
        $open = array_column(Delivery::OPEN, 'value');
        $isOpen = 'deliveries.status IN (?, ?)';
        $due = 'deliveries.expected_payment_date';
        $value = 'deliveries.estimated_value';

        return $deliveries
            ->where('deliveries.status', '!=', DeliveryStatus::Cancelled)
            ->toBase()
            ->selectRaw("SUM(IF({$due} BETWEEN ? AND ?, {$value}, 0)) AS due", [$from, $to])
            ->selectRaw("SUM(IF(deliveries.status = ? AND {$due} BETWEEN ? AND ?, {$value}, 0)) AS paid", [DeliveryStatus::Paid->value, $from, $to])
            ->selectRaw("SUM(IF({$isOpen}, {$value}, 0)) AS unpaid", $open)
            ->selectRaw("SUM(IF({$isOpen} AND {$due} < ?, {$value}, 0)) AS overdue", [...$open, $today])
            ->selectRaw("SUM({$isOpen} AND {$due} < ?) AS overdue_count", [...$open, $today])
            ->selectRaw("SUM({$isOpen} AND {$due} BETWEEN ? AND ?) AS soon_count", [...$open, $today, $soon]);
    }

    /**
     * Sums of no rows are null.
     *
     * @return Figures
     */
    private function figures(object $row): array
    {
        return [
            'due_value' => Money::of((string) ($row->due ?? 0)),
            'paid_value' => Money::of((string) ($row->paid ?? 0)),
            'unpaid_value' => Money::of((string) ($row->unpaid ?? 0)),
            'overdue_value' => Money::of((string) ($row->overdue ?? 0)),
            'overdue_deliveries' => (int) ($row->overdue_count ?? 0),
            'due_soon_count' => (int) ($row->soon_count ?? 0),
        ];
    }
}
