<?php

namespace App\Support\Dashboards;

use App\Enums\DashboardKind;
use App\Enums\SampleRequestStatus;
use App\Models\MonthClosing;
use App\Models\SampleRequest;
use App\Models\User;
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
        return [
            'month' => $criteria->month,
            'is_final' => MonthClosing::isClosed($criteria->month),
            // The plans come with BE-45. The last three count what a plan names.
            'has_plan' => false,
            'visits' => Target::none(CountedVisits::of($viewer, $criteria->ofMonth())->count()),
            'category_visits' => Target::none(),
            'item_discussions' => Target::none(),
            'item_samples' => Target::none(),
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
