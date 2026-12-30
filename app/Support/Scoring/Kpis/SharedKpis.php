<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Kpi;
use App\Models\ManualRating;
use App\Support\Dashboards\TaskCompletion;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Support\Collection;

/**
 * The indicators that several roles have, worked out alike for all of them.
 * `reports_on_time` comes with the periodic reports (BE-44).
 *
 * @phpstan-import-type Measures from RoleKpis
 */
final readonly class SharedKpis
{
    public function __construct(private TaskCompletion $tasks) {}

    /**
     * @param  list<int>  $userIds
     * @param  Collection<array-key, ManualRating>  $ratings  Of the month, by the user's id.
     * @return array<int, Measures>
     */
    public function measure(ScoringPeriod $period, array $userIds, Collection $ratings): array
    {
        $tasks = $this->tasks->counts($period->start, $period->end);
        $measures = [];

        foreach ($userIds as $id) {
            $rating = $ratings->get($id);
            // One waiting for review says nothing yet: its delay is not the employee's.
            $reviewed = (int) ($tasks[$id]->due ?? 0) - (int) ($tasks[$id]->in_review ?? 0);
            $onTime = Measure::share((int) ($tasks[$id]->on_time ?? 0), $reviewed);

            $measures[$id] = [
                Kpi::TasksOnTime->value => $onTime,
                Kpi::ManualRating->value => $rating === null ? null : Measure::percent((float) $rating->score->value),
                // Of the tasks and the reports, those there are.
                Kpi::Commitment->value => $onTime,
                // The other departments' requests join the tasks with BE-43.
                Kpi::ResponseSpeed->value => $onTime,
            ];
        }

        return $measures;
    }
}
