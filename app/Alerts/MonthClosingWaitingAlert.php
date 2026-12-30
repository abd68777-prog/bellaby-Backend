<?php

namespace App\Alerts;

use App\Enums\NotificationType;
use App\Models\ManualRating;
use App\Models\MonthClosing;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Dashboards\MonthStatus;
use App\Support\Scoring\MonthRoster;

/**
 * The ratings a month still needs before it can be closed: told when the month
 * is over, and every day once it should have been closed. The missing expenses
 * join with BE-47.
 */
final readonly class MonthClosingWaitingAlert implements ScheduledAlert
{
    public function __construct(
        private MonthRoster $roster,
        private MonthStatus $months,
        private BusinessCalendar $calendar,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::MonthClosingWaiting;
    }

    /**
     * @return iterable<DueAlert>
     */
    public function due(): iterable
    {
        $raters = User::permission(ManualRating::RATE)->whereNull('deactivated_at')->get();
        $closings = MonthClosing::query()->whereNull('closed_at')->get()->keyBy('month');

        foreach ($this->roster->monthsToClose() as $month) {
            // The row comes with the list of who is rated, the night before.
            $closing = $closings->get($month);
            $missing = $closing === null ? 0 : $this->roster->missingRatings($month)->count();

            if ($closing !== null && $missing > 0) {
                $today = $this->calendar->today();

                yield new DueAlert(
                    $closing->id,
                    "{$month} · تقييمات يدوية ناقصة: {$missing}",
                    $raters,
                    $today > $this->months->fifthWorkDay($month) ? $today : 'month_over',
                );
            }
        }
    }
}
