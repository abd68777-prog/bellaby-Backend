<?php

namespace App\Alerts;

use App\Enums\NotificationType;
use App\Enums\ReportStatus;
use App\Models\PeriodicReport;
use App\Support\BusinessCalendar;

/**
 * Mandatory reports that were not sent and are due within a work day, told to
 * their authors.
 */
final readonly class PeriodicReportDueAlert implements ScheduledAlert
{
    private const int WORK_HOURS_AHEAD = 24;

    public function __construct(private BusinessCalendar $calendar) {}

    public function type(): NotificationType
    {
        return NotificationType::PeriodicReportDue;
    }

    /**
     * @return iterable<DueAlert>
     */
    public function due(): iterable
    {
        $reports = PeriodicReport::query()
            ->where('status', ReportStatus::Draft)
            ->where('deadline_at', '<=', $this->calendar->addWorkHours(now(), self::WORK_HOURS_AHEAD))
            ->whereRelation('author', 'deactivated_at', null)
            ->with('author');

        foreach ($reports->lazyById() as $report) {
            // Handed to another head with another deadline, it is announced again.
            yield new DueAlert($report->id, $report->title(), [$report->author], (string) $report->deadline_at?->toIso8601ZuluString());
        }
    }
}
