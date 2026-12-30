<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Container\Attributes\Config;

/**
 * "Today", midnight and the month as the business counts them, in Damascus.
 * Instants come back in UTC, ready to compare with stored timestamps.
 */
final readonly class BusinessCalendar
{
    public function __construct(
        #[Config('app.business_timezone')] private string $timezone,
        private Holidays $holidays,
    ) {}

    /**
     * Today's date as Y-m-d.
     */
    public function today(): string
    {
        return $this->dateOf(CarbonImmutable::now());
    }

    /**
     * The current month as Y-m.
     */
    public function currentMonth(): string
    {
        return $this->monthOf(CarbonImmutable::now());
    }

    /**
     * The month after the current one, as Y-m.
     */
    public function nextMonth(): string
    {
        return $this->monthOf($this->endOfMonth($this->currentMonth()));
    }

    /**
     * The business date (Y-m-d) an instant falls on.
     */
    public function dateOf(DateTimeInterface $instant): string
    {
        return $this->local($instant)->format('Y-m-d');
    }

    /**
     * The hour (H:i) an instant falls on.
     */
    public function timeOf(DateTimeInterface $instant): string
    {
        return $this->local($instant)->format('H:i');
    }

    /**
     * The business month (Y-m) an instant falls in.
     */
    public function monthOf(DateTimeInterface $instant): string
    {
        return $this->local($instant)->format('Y-m');
    }

    /**
     * The instant a business date (Y-m-d) begins.
     */
    public function startOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->timezone)->utc();
    }

    /**
     * The instant a business date (Y-m-d) is over: the start of the next one.
     * Compare with `<`, never `<=`.
     */
    public function endOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->timezone)->addDay()->utc();
    }

    /**
     * The instant a business month (Y-m) begins.
     */
    public function startOfMonth(string $month): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month, $this->timezone)->utc();
    }

    /**
     * The instant a business month (Y-m) is over: the start of the next one.
     * Compare with `<`, never `<=`.
     */
    public function endOfMonth(string $month): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month, $this->timezone)->addMonth()->utc();
    }

    /**
     * The work days of a period, both days included, without walking through it.
     */
    public function workDaysBetween(string $from, string $to): int
    {
        $start = CarbonImmutable::parse($from);
        $days = (int) $start->diffInDays(CarbonImmutable::parse($to)) + 1;
        // One Friday in every whole week, and maybe one in the days left over.
        $fridays = intdiv($days, 7);

        for ($day = $start->addDays($fridays * 7), $left = $days % 7; $left > 0; $day = $day->addDay(), $left--) {
            $fridays += $day->isFriday() ? 1 : 0;
        }

        $holidays = array_filter($this->holidays->between($from, $to), fn (string $date): bool => ! CarbonImmutable::parse($date)->isFriday());

        return $days - $fridays - count($holidays);
    }

    /**
     * The n-th work day (Y-m-d) from a date on, the date itself included.
     */
    public function nthWorkDayFrom(string $date, int $n): string
    {
        return $this->nthWorkDay(CarbonImmutable::parse($date), $n, 1);
    }

    /**
     * The n-th work day (Y-m-d) back from a date, the date itself included.
     */
    public function nthWorkDayBackFrom(string $date, int $n): string
    {
        return $this->nthWorkDay(CarbonImmutable::parse($date), $n, -1);
    }

    /**
     * The instant a number of work hours after another. The contract names no
     * opening times, so every hour of a work day counts.
     */
    public function addWorkHours(DateTimeInterface $instant, int $hours): CarbonImmutable
    {
        $moment = $this->local($instant);
        $seconds = $hours * 3600;

        while (true) {
            $nextDay = $moment->startOfDay()->addDay();

            if ($this->isWorkDay($moment)) {
                $secondsLeft = $nextDay->getTimestamp() - $moment->getTimestamp();

                if ($seconds <= $secondsLeft) {
                    return $moment->addSeconds($seconds)->utc();
                }

                $seconds -= $secondsLeft;
            }

            $moment = $nextDay;
        }
    }

    /**
     * The work hours that pass from one instant to a later one, counted as
     * `addWorkHours()` counts them.
     */
    public function workHoursBetween(DateTimeInterface $from, DateTimeInterface $to): float
    {
        $end = $to->getTimestamp();
        $seconds = 0;

        for ($moment = $this->local($from); $moment->getTimestamp() < $end; $moment = $nextDay) {
            $nextDay = $moment->startOfDay()->addDay();

            if ($this->isWorkDay($moment)) {
                $seconds += min($nextDay->getTimestamp(), $end) - $moment->getTimestamp();
            }
        }

        return $seconds / 3600;
    }

    /**
     * Whether a business date (Y-m-d) is off: a Friday or an official holiday.
     */
    public function isDayOff(string $date): bool
    {
        return ! $this->isWorkDay(CarbonImmutable::parse($date));
    }

    private function nthWorkDay(CarbonImmutable $day, int $n, int $step): string
    {
        while (true) {
            if ($this->isWorkDay($day) && --$n <= 0) {
                return $day->toDateString();
            }

            $day = $day->addDays($step);
        }
    }

    /**
     * Fridays and the official holidays are off.
     */
    private function isWorkDay(CarbonImmutable $localDay): bool
    {
        return ! $localDay->isFriday() && ! $this->holidays->has($localDay->format('Y-m-d'));
    }

    private function local(DateTimeInterface $instant): CarbonImmutable
    {
        return CarbonImmutable::instance($instant)->setTimezone($this->timezone);
    }
}
