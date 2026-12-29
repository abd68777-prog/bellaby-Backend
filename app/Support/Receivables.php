<?php

namespace App\Support;

use App\Enums\DeliveryStatus;
use App\Enums\SettingGroup;
use App\Models\Delivery;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What customers owe. A period goes by the expected payment date: of what fell
 * due in it, how much was paid. Cancelled deliveries count nowhere; written
 * off ones were due and not paid.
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
     * One row per agent with deliveries in the query. Overdue and due soon are
     * as of today, whatever the period.
     *
     * @param  Builder<Delivery>  $deliveries  Already limited to what the viewer sees.
     * @return array<int, array{due_value: Money, paid_value: Money, overdue_value: Money, overdue_deliveries: int, due_soon_count: int}>
     */
    public function byAgent(Builder $deliveries, string $from, string $to): array
    {
        $today = $this->calendar->today();
        $soon = CarbonImmutable::parse($today)->addDays((int) Setting::valuesOf(SettingGroup::General)['payment_alert_days_before'])->toDateString();
        $open = array_column(Delivery::OPEN, 'value');
        $inPeriod = 'expected_payment_date BETWEEN ? AND ?';

        $rows = (clone $deliveries)
            ->where('deliveries.status', '!=', DeliveryStatus::Cancelled)
            ->toBase()
            ->groupBy('deliveries.agent_id')
            ->select('deliveries.agent_id')
            ->selectRaw("SUM(IF({$inPeriod}, estimated_value, 0)) AS due", [$from, $to])
            ->selectRaw("SUM(IF(status = ? AND {$inPeriod}, estimated_value, 0)) AS paid", [DeliveryStatus::Paid->value, $from, $to])
            ->selectRaw('SUM(IF(status IN (?, ?) AND expected_payment_date < ?, estimated_value, 0)) AS overdue', [...$open, $today])
            ->selectRaw('SUM(status IN (?, ?) AND expected_payment_date < ?) AS overdue_count', [...$open, $today])
            ->selectRaw('SUM(status IN (?, ?) AND expected_payment_date BETWEEN ? AND ?) AS soon_count', [...$open, $today, $soon])
            ->get();

        return $rows->mapWithKeys(fn (object $row): array => [(int) $row->agent_id => [
            'due_value' => Money::of((string) $row->due),
            'paid_value' => Money::of((string) $row->paid),
            'overdue_value' => Money::of((string) $row->overdue),
            'overdue_deliveries' => (int) $row->overdue_count,
            'due_soon_count' => (int) $row->soon_count,
        ]])->all();
    }

    public function rate(Money $paid, Money $due): float
    {
        return $due->toChartValue() > 0 ? round($paid->toChartValue() / $due->toChartValue() * 100, 2) : 0.0;
    }
}
