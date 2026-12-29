<?php

namespace App\Alerts;

use App\Enums\NotificationType;
use App\Support\BusinessCalendar;
use Illuminate\Database\Eloquent\Builder;

final class PaymentDueTodayAlert extends PaymentAlert
{
    public function __construct(private readonly BusinessCalendar $calendar) {}

    public function type(): NotificationType
    {
        return NotificationType::PaymentDueToday;
    }

    protected function limit(Builder $deliveries): void
    {
        $deliveries->where('expected_payment_date', $this->calendar->today());
    }
}
