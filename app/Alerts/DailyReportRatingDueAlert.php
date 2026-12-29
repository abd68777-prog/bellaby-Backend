<?php

namespace App\Alerts;

use App\Auth\DataScope;
use App\Enums\NotificationType;
use App\Enums\UserType;
use App\Models\DailyReport;
use App\Models\User;

/**
 * Daily reports whose time to rate ends within a day, told to who can rate
 * them. One that ran out in the last day is told too, so that a run that came
 * late loses none.
 */
final readonly class DailyReportRatingDueAlert implements ScheduledAlert
{
    private const int HOURS_AROUND = 24;

    /**
     * No deadline is further than this from when its report arrived, however
     * long the days off.
     */
    private const int LOOK_BACK_DAYS = 30;

    public function type(): NotificationType
    {
        return NotificationType::DailyReportRatingDue;
    }

    /**
     * @return iterable<DueAlert>
     */
    public function due(): iterable
    {
        $reports = DailyReport::query()
            ->whereNull('rated_at')
            ->where('received_at', '>=', now()->subDays(self::LOOK_BACK_DAYS))
            ->with('session.rep')
            ->orderBy('received_at')
            ->get()
            ->filter(fn (DailyReport $report): bool => $report->ratingDeadline()->between(now()->subHours(self::HOURS_AROUND), now()->addHours(self::HOURS_AROUND)));

        if ($reports->isEmpty()) {
            return;
        }

        // Each rater with the representatives they see.
        $raters = User::permission(DailyReport::RATE)->whereNull('deactivated_at')->with(['governorates', 'roles'])->get()
            ->map(function (User $rater): array {
                $reps = User::query()->where('type', UserType::Rep);
                DataScope::of($rater)->limitByRep($reps, 'id');

                return ['user' => $rater, 'reps' => array_flip($reps->pluck('id')->all())];
            });

        foreach ($reports as $report) {
            $rep = $report->session->rep;

            yield new DueAlert(
                $report->id,
                "{$rep->name} — {$report->session->work_date}",
                $raters->filter(fn (array $rater): bool => isset($rater['reps'][$rep->id]))->pluck('user')->all(),
            );
        }
    }
}
