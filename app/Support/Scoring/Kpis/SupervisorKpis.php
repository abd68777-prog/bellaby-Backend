<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Kpi;
use App\Enums\UserType;
use App\Enums\VisitVerification;
use App\Models\DailyReport;
use App\Models\User;
use App\Models\Visit;
use App\Support\Dashboards\VisitedPoints;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Collection;

/**
 * A supervisor's representatives are those who cover any of their governorates
 * now, as for `App\Auth\DataScope`.
 */
final readonly class SupervisorKpis implements RoleKpis
{
    public function __construct(
        private DailyReports $reports,
        private VisitedPoints $visitedPoints,
    ) {}

    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        $reps = User::query()->where('type', UserType::Rep)->with('governorates:id')->get(['id']);
        $points = $this->visitedPoints->byGovernorate(null, $period->toCriteria(), $period->end);
        $visits = $this->visits($period);
        // One whose time to be rated still runs says nothing yet.
        $reports = $this->reports->of($period)
            ->filter(fn (DailyReport $report): bool => $report->rated_at !== null || $report->ratingDeadline()->isPast());
        $measures = [];

        foreach ($users->load('governorates') as $supervisor) {
            $governorateIds = $supervisor->governorates->modelKeys();
            $repIds = $reps->filter(fn (User $rep): bool => $rep->governorates->contains(fn ($governorate): bool => in_array($governorate->id, $governorateIds, true)))->modelKeys();
            $ofTeam = $reports->whereIn('session.rep_id', $repIds);
            $teamVisits = array_intersect_key($visits, array_flip($repIds));
            $ownPoints = array_intersect_key($points, array_flip($governorateIds));

            $measures[$supervisor->id] = [
                Kpi::RepsPerformance->value => Measure::average(array_values(array_intersect_key($repTotals, array_flip($repIds)))),
                Kpi::DailyReportsReview->value => Measure::share($ofTeam->where('rated_within_work_hours', true)->count(), $ofTeam->count()),
                Kpi::GovernoratesCoverage->value => Measure::share(array_sum(array_column($ownPoints, 'visited')), array_sum(array_column($ownPoints, 'points'))),
                Kpi::RepsVisitQuality->value => Measure::without(array_sum(array_column($teamVisits, 'rejected')), array_sum(array_column($teamVisits, 'made'))),
            ];
        }

        return $measures;
    }

    /**
     * @return array<int, array{made: int, rejected: int}> By the representative's id.
     */
    private function visits(ScoringPeriod $period): array
    {
        return Visit::query()
            ->whereNotNull('ended_at')
            ->where('started_at', '>=', $period->start)
            ->where('started_at', '<', $period->end)
            ->toBase()
            ->groupBy('rep_id')
            ->selectRaw('rep_id, COUNT(*) AS made, SUM(verification_status = ?) AS rejected', [VisitVerification::Rejected->value])
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->rep_id => ['made' => (int) $row->made, 'rejected' => (int) $row->rejected]])
            ->all();
    }
}
