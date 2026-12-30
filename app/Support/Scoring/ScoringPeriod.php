<?php

namespace App\Support\Scoring;

use App\Support\BusinessCalendar;
use App\Support\Dashboards\DashboardCriteria;
use App\Support\Reports\ReportCriteria;
use Carbon\CarbonImmutable;

/**
 * The part of a month that has passed. What is not due yet counts for nobody
 * and against nobody.
 */
final readonly class ScoringPeriod
{
    /**
     * @param  string  $month  Y-m.
     * @param  CarbonImmutable  $start  The instant it begins.
     * @param  CarbonImmutable  $end  The instant it is over, or now. Compare with `<`.
     * @param  string  $firstDay  Y-m-d.
     * @param  string  $lastFullDay  The last of its days that is over, Y-m-d. Before `$firstDay` when none is.
     */
    private function __construct(
        public string $month,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public string $firstDay,
        public string $lastFullDay,
    ) {}

    public static function of(string $month, BusinessCalendar $calendar): self
    {
        $firstDay = "{$month}-01";
        $yesterday = CarbonImmutable::parse($calendar->today())->subDay()->toDateString();

        return new self(
            $month,
            $calendar->startOfMonth($month),
            CarbonImmutable::now()->min($calendar->endOfMonth($month)),
            $firstDay,
            min(CarbonImmutable::parse($firstDay)->endOfMonth()->toDateString(), $yesterday),
        );
    }

    public function previousMonth(): string
    {
        return CarbonImmutable::parse($this->firstDay)->subMonth()->format('Y-m');
    }

    /**
     * For the calculators that boards and reports share.
     */
    public function toCriteria(): ReportCriteria
    {
        return $this->toDashboardCriteria()->ofMonth();
    }

    public function toDashboardCriteria(): DashboardCriteria
    {
        return new DashboardCriteria($this->month);
    }
}
