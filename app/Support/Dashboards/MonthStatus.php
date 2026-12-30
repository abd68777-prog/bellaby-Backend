<?php

namespace App\Support\Dashboards;

use App\Enums\MonthState;
use App\Models\MonthClosing;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;

/**
 * Whether a month is open, waits to be closed or is closed.
 */
final readonly class MonthStatus
{
    /**
     * A month is closed after this many work days of the next one.
     */
    private const int WORK_DAYS_OF_GRACE = 5;

    public function __construct(private BusinessCalendar $calendar) {}

    public function of(string $month): MonthState
    {
        return match (true) {
            MonthClosing::isClosed($month) => MonthState::Closed,
            $this->calendar->today() > $this->fifthWorkDay($month) => MonthState::Waiting,
            default => MonthState::Open,
        };
    }

    /**
     * The day (Y-m-d) at whose end the month is due to be closed: the fifth
     * work day of the month after it.
     */
    public function fifthWorkDay(string $month): string
    {
        $nextMonth = CarbonImmutable::parse("{$month}-01")->addMonth()->toDateString();

        return $this->calendar->nthWorkDayFrom($nextMonth, self::WORK_DAYS_OF_GRACE);
    }
}
