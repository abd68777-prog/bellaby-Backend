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
     * The business date (Y-m-d) an instant falls on.
     */
    public function dateOf(DateTimeInterface $instant): string
    {
        return $this->local($instant)->format('Y-m-d');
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

    private function local(DateTimeInterface $instant): CarbonImmutable
    {
        return CarbonImmutable::instance($instant)->setTimezone($this->timezone);
    }
}
