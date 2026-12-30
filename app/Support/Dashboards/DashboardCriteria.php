<?php

namespace App\Support\Dashboards;

use App\Support\BusinessCalendar;
use App\Support\Reports\ReportCriteria;
use Carbon\CarbonImmutable;

/**
 * The month of a board and what it is limited to.
 */
final readonly class DashboardCriteria
{
    /**
     * @param  string  $month  Y-m.
     */
    public function __construct(
        public string $month,
        public ?int $agentId = null,
        public ?int $repId = null,
        public ?int $governorateId = null,
    ) {}

    public function firstDay(): string
    {
        return "{$this->month}-01";
    }

    public function lastDay(): string
    {
        return CarbonImmutable::parse($this->firstDay())->endOfMonth()->toDateString();
    }

    public function ofMonth(): ReportCriteria
    {
        return new ReportCriteria($this->firstDay(), $this->lastDay(), $this->agentId, $this->repId, $this->governorateId);
    }

    public function ofToday(): ReportCriteria
    {
        $today = app(BusinessCalendar::class)->today();

        return new ReportCriteria($today, $today, $this->agentId, $this->repId, $this->governorateId);
    }
}
