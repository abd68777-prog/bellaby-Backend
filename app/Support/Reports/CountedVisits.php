<?php

namespace App\Support\Reports;

use App\Enums\VisitVerification;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;

/**
 * The visits that count in a report: those that ended and were not rejected.
 */
final readonly class CountedVisits
{
    /**
     * The governorate is that of the point, as in the list of visits.
     *
     * @return Builder<Visit>
     */
    public static function of(User $viewer, ReportCriteria $criteria): Builder
    {
        return self::ofEveryone($criteria)->visibleTo($viewer);
    }

    /**
     * Whoever asks, such as for a plan or a score.
     *
     * @return Builder<Visit>
     */
    public static function ofEveryone(ReportCriteria $criteria): Builder
    {
        $visits = Visit::query()
            ->whereNotNull('visits.ended_at')
            ->where('visits.verification_status', '!=', VisitVerification::Rejected)
            ->when($criteria->repId !== null, fn (Builder $query) => $query->where('visits.rep_id', $criteria->repId))
            ->when($criteria->governorateId !== null, fn (Builder $query) => $query->whereRelation('visitPoint', 'governorate_id', $criteria->governorateId));

        return $criteria->applyPeriod($visits, 'visits.started_at');
    }
}
