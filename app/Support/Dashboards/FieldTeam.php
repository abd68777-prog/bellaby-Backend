<?php

namespace App\Support\Dashboards;

use App\Auth\DataScope;
use App\Enums\UserType;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Reports\CountedVisits;
use Illuminate\Database\Eloquent\Builder;

/**
 * The active representatives the viewer follows, and their day. The governorate
 * is one they cover; for a visit, that of the point.
 */
final readonly class FieldTeam
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * @return Builder<User>
     */
    public function reps(User $viewer, DashboardCriteria $criteria): Builder
    {
        $reps = User::query()
            ->where('users.type', UserType::Rep)
            ->whereNull('users.deactivated_at')
            ->when($criteria->repId !== null, fn (Builder $query) => $query->whereKey($criteria->repId))
            ->when($criteria->governorateId !== null, fn (Builder $query) => $query
                ->whereHas('governorates', fn (Builder $governorates) => $governorates->whereKey($criteria->governorateId)));
        DataScope::of($viewer)->limitByRep($reps, 'users.id');

        return $reps;
    }

    /**
     * @return array{reps_started_today: int, planned_visits_today: int}
     */
    public function today(User $viewer, DashboardCriteria $criteria): array
    {
        $day = AttendanceSession::query()
            ->where('work_date', $this->calendar->today())
            ->whereIn('rep_id', $this->reps($viewer, $criteria)->select('users.id'))
            ->toBase()
            ->selectRaw('COUNT(DISTINCT rep_id) AS started, COALESCE(SUM(planned_visits), 0) AS planned')
            ->first();

        return ['reps_started_today' => (int) ($day->started ?? 0), 'planned_visits_today' => (int) ($day->planned ?? 0)];
    }

    public function visitsToday(User $viewer, DashboardCriteria $criteria): int
    {
        return CountedVisits::of($viewer, $criteria->ofToday())->count();
    }
}
