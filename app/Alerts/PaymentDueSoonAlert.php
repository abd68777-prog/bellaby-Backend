<?php

namespace App\Alerts;

use App\Enums\NotificationType;
use App\Enums\SettingGroup;
use App\Models\Setting;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class PaymentDueSoonAlert extends PaymentAlert
{
    public function __construct(private readonly BusinessCalendar $calendar) {}

    public function type(): NotificationType
    {
        return NotificationType::PaymentDueSoon;
    }

    /**
     * Due within the days of the setting, and not yet today.
     */
    protected function limit(Builder $deliveries): void
    {
        $today = $this->calendar->today();
        $days = (int) Setting::valuesOf(SettingGroup::General)['payment_alert_days_before'];

        $deliveries->where('expected_payment_date', '>', $today)
            ->where('expected_payment_date', '<=', CarbonImmutable::parse($today)->addDays($days)->toDateString());
    }
}
