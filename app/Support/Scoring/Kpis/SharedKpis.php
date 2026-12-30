<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Kpi;
use App\Models\ManualRating;
use App\Support\BusinessCalendar;
use App\Support\Dashboards\TaskCompletion;
use App\Support\PeriodicReports\ReportTimeliness;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Support\Collection;

/**
 * The indicators that several roles have, worked out alike for all of them.
 * `reports_on_time` is of the periodic reports: a representative has another.
 *
 * @phpstan-import-type Measures from RoleKpis
 */
final readonly class SharedKpis
{
    public function __construct(private TaskCompletion $tasks, private ReportTimeliness $reports, private BusinessCalendar $calendar) {}

    /**
     * @param  list<int>  $userIds
     * @param  Collection<array-key, ManualRating>  $ratings  Of the month, by the user's id.
     * @return array<int, Measures>
     */
    public function measure(ScoringPeriod $period, array $userIds, Collection $ratings): array
    {
        $tasks = $this->tasks->counts($period->start, $period->end);
        $reports = $this->reports->counts($period->start, $this->calendar->endOfMonth($period->month));
        $measures = [];

        foreach ($userIds as $id) {
            $rating = $ratings->get($id);
            // One waiting for review says nothing yet: its delay is not the employee's.
            $reviewed = (int) ($tasks[$id]->due ?? 0) - (int) ($tasks[$id]->in_review ?? 0);
            $onTime = Measure::share((int) ($tasks[$id]->on_time ?? 0), $reviewed);

            $reported = isset($reports[$id]) ? Measure::share($reports[$id]['on_time'], $reports[$id]['due']) : null;

            $measures[$id] = [
                Kpi::TasksOnTime->value => $onTime,
                Kpi::ManualRating->value => $rating === null ? null : Measure::percent((float) $rating->score->value),
                // Of the tasks and the reports, those there are.
                Kpi::Commitment->value => Measure::average(array_values(array_map(
                    fn (Measure $measure): float => $measure->points,
                    array_filter([$onTime, $reported]),
                ))),
                Kpi::ReportsOnTime->value => $reported,
                // The other departments' requests join the tasks with BE-43.
                Kpi::ResponseSpeed->value => $onTime,
            ];
        }

        return $measures;
    }
}
