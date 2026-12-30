<?php

namespace App\Support\Dashboards;

use App\Auth\DataScope;
use App\Enums\VisitPointStatus;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use App\Support\Reports\ReportCriteria;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The points that are active now, and how many of them had a visit in the
 * period that ended and was not rejected.
 */
final readonly class VisitedPoints
{
    /**
     * With a representative, only their visits count, and only the points of
     * the governorates they cover.
     *
     * @param  ?User  $viewer  Null for every governorate.
     * @param  ?CarbonInterface  $addedBefore  Leaves out the points added since.
     * @return array<int, array{visited: int, points: int}> By the governorate's id.
     */
    public function byGovernorate(?User $viewer, ReportCriteria $criteria, ?CarbonInterface $addedBefore = null): array
    {
        // Not `Visit::visibleTo()`: the figure is of the points, and a sales
        // manager may see it without seeing the visits.
        $visits = $criteria->applyPeriod(Visit::query()->counted(), 'visits.started_at')
            ->whereNotNull('visits.ended_at')
            ->whereColumn('visits.visit_point_id', 'visit_points.id')
            ->when($criteria->repId !== null, fn (Builder $query) => $query->where('visits.rep_id', $criteria->repId))
            ->selectRaw('1')
            ->toBase();

        $points = VisitPoint::query()
            ->where('visit_points.status', VisitPointStatus::Active)
            ->when($addedBefore !== null, fn (Builder $query) => $query->where('visit_points.created_at', '<', $addedBefore))
            ->when($criteria->governorateId !== null, fn (Builder $query) => $query->where('visit_points.governorate_id', $criteria->governorateId))
            ->when($criteria->repId !== null, fn (Builder $query) => $query
                ->whereHas('governorate.users', fn (Builder $reps) => $reps->whereKey($criteria->repId)));

        if ($viewer !== null) {
            DataScope::of($viewer)->limitByGovernorate($points, 'visit_points.governorate_id');
        }

        return $points->toBase()
            ->groupBy('visit_points.governorate_id')
            ->select('visit_points.governorate_id')
            ->selectRaw('COUNT(*) AS points')
            ->selectRaw("SUM(EXISTS ({$visits->toSql()})) AS visited", $visits->getBindings())
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->governorate_id => ['visited' => (int) $row->visited, 'points' => (int) $row->points]])
            ->all();
    }

    public function rate(User $viewer, ReportCriteria $criteria): float
    {
        $rows = $this->byGovernorate($viewer, $criteria);

        return Percentage::of(array_sum(array_column($rows, 'visited')), array_sum(array_column($rows, 'points')));
    }
}
