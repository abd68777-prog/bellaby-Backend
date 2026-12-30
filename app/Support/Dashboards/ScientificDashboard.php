<?php

namespace App\Support\Dashboards;

use App\Auth\DataScope;
use App\Enums\DashboardKind;
use App\Enums\Department;
use App\Enums\PlanMetric;
use App\Enums\SampleRequestStatus;
use App\Models\MonthClosing;
use App\Models\PlanRow;
use App\Models\SampleRequest;
use App\Models\User;
use App\Support\Plans\PlanActuals;
use App\Support\Plans\PlanInForce;
use App\Support\Reports\CountedVisits;
use Illuminate\Database\Eloquent\Builder;

/**
 * A month of visits, and today of the representatives.
 */
final readonly class ScientificDashboard implements Dashboard
{
    public function __construct(
        private FieldTeam $team,
        private VisitedPoints $visitedPoints,
        private PlanActuals $actuals,
    ) {}

    public function kind(): DashboardKind
    {
        return DashboardKind::ScientificManager;
    }

    public function filters(): array
    {
        return ['month', 'rep_id', 'governorate_id'];
    }

    public function figures(User $viewer, DashboardCriteria $criteria): array
    {
        $plan = PlanInForce::of(Department::ScientificOffice, $criteria->month);
        // A plan is of the whole department: no target for one representative or governorate.
        $hasTarget = $criteria->repId === null && $criteria->governorateId === null && ! DataScope::of($viewer)->isLimited();
        $visits = CountedVisits::of($viewer, $criteria->ofMonth());
        $actuals = $this->actuals->of($plan->rows(PlanMetric::CategoryVisits, PlanMetric::ItemDiscussions, PlanMetric::ItemSamples), $criteria->month, $visits);
        $figure = fn (PlanMetric $metric, ?int $actual): array => Target::of($hasTarget ? $plan->total($metric) : null, $actual);
        // Only what the plan names counts, so there is nothing to count without it.
        $achieved = function (PlanMetric $metric) use ($plan, $actuals): ?int {
            $rows = $plan->rows($metric);

            return $rows->isEmpty() ? null : (int) $rows->sum(fn (PlanRow $row): int => (int) $actuals[$row->id]);
        };

        return [
            'month' => $criteria->month,
            'is_final' => MonthClosing::isClosed($criteria->month),
            'has_plan' => $plan->exists,
            'visits' => $figure(PlanMetric::Visits, $visits->count()),
            'category_visits' => $figure(PlanMetric::CategoryVisits, $achieved(PlanMetric::CategoryVisits)),
            'item_discussions' => $figure(PlanMetric::ItemDiscussions, $achieved(PlanMetric::ItemDiscussions)),
            'item_samples' => $figure(PlanMetric::ItemSamples, $achieved(PlanMetric::ItemSamples)),
            'visits_today' => $this->team->visitsToday($viewer, $criteria),
            'reps_started_today' => $this->team->today($viewer, $criteria)['reps_started_today'],
            'reps_total' => $this->team->reps($viewer, $criteria)->count(),
            'visited_points_pct' => $this->visitedPoints->rate($viewer, $criteria->ofMonth()),
            'sample_requests_open_count' => $this->openSampleRequests($viewer, $criteria),
        ];
    }

    /**
     * Those the viewer sees in `GET /sample-requests` that nobody answered.
     */
    private function openSampleRequests(User $viewer, DashboardCriteria $criteria): int
    {
        return SampleRequest::query()
            ->visibleTo($viewer)
            ->where('sample_requests.status', SampleRequestStatus::New)
            ->when($criteria->repId !== null, fn (Builder $query) => $query->where('sample_requests.rep_id', $criteria->repId))
            ->when($criteria->governorateId !== null, fn (Builder $query) => $query
                ->whereHas('rep.governorates', fn (Builder $governorates) => $governorates->whereKey($criteria->governorateId)))
            ->count();
    }
}
