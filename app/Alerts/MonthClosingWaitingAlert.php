<?php

namespace App\Alerts;

use App\Enums\NotificationType;
use App\Models\Expense;
use App\Models\ManualRating;
use App\Models\MonthClosing;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Dashboards\MonthStatus;
use App\Support\Expenses\MonthBudget;
use App\Support\Scoring\MonthRoster;

/**
 * The ratings and the expenses a month still needs before it can be closed:
 * told when the month is over, and every day once it should have been closed.
 * Everyone hears of what they enter themselves.
 */
final readonly class MonthClosingWaitingAlert implements ScheduledAlert
{
    public function __construct(
        private MonthRoster $roster,
        private MonthBudget $budget,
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
        $accountants = User::permission(Expense::ENTER)->whereNull('deactivated_at')->get();
        $closings = MonthClosing::query()->whereNull('closed_at')->get()->keyBy('month');
        $today = $this->calendar->today();

        foreach ($this->roster->monthsToClose() as $month) {
            // The row comes with the list of who is rated, the night before.
            $closing = $closings->get($month);

            if ($closing === null) {
                continue;
            }

            $ratings = $this->roster->missingRatings($month)->count();
            $expenses = $this->budget->missing($month)->count();
            $occurrence = $today > $this->months->fifthWorkDay($month) ? $today : 'month_over';

            foreach ($raters->merge($accountants) as $user) {
                $missing = array_filter([
                    $ratings > 0 && $raters->contains($user) ? "تقييمات يدوية ناقصة: {$ratings}" : null,
                    $expenses > 0 && $accountants->contains($user) ? "مصاريف ناقصة: {$expenses}" : null,
                ]);

                if ($missing !== []) {
                    yield new DueAlert($closing->id, "{$month} · ".implode(' · ', $missing), [$user], $occurrence);
                }
            }
        }
    }
}
