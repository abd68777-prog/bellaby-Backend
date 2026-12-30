<?php

namespace App\Support\Dashboards;

use App\Enums\DashboardKind;
use App\Enums\LeaveStatus;
use App\Models\DailyReport;
use App\Models\Leave;
use App\Models\User;
use App\Support\AttendanceRows;
use App\Support\BusinessCalendar;
use App\Support\WorkedDays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Today of the representatives of a supervisor's governorates, and what waits
 * for the supervisor.
 */
final readonly class SupervisorDashboard implements Dashboard
{
    /**
     * The work days, before today, that the attendance alerts look back on.
     */
    private const int ALERT_WORK_DAYS = 5;

    public function __construct(
        private FieldTeam $team,
        private AttendanceRows $attendance,
        private WorkedDays $workedDays,
        private BusinessCalendar $calendar,
    ) {}

    public function kind(): DashboardKind
    {
        return DashboardKind::Supervisor;
    }

    public function filters(): array
    {
        return ['rep_id', 'governorate_id'];
    }

    public function figures(User $viewer, DashboardCriteria $criteria): array
    {
        $today = $this->calendar->today();
        $reps = $this->team->reps($viewer, $criteria);

        return [
            'work_date' => $today,
            'is_holiday' => $this->calendar->isDayOff($today),
            'visits_today' => $this->team->visitsToday($viewer, $criteria),
            ...$this->team->today($viewer, $criteria),
            'reps_total' => (clone $reps)->count(),
            'reps_on_leave_today' => $reps->whereIn('users.id', Leave::query()->approvedOn($today)->select('leaves.user_id'))->count(),
            ...$this->ratings($viewer, $criteria),
            'leaves_pending' => $this->pendingLeaves($viewer, $criteria),
            'attendance_alerts' => $this->attendanceAlerts($viewer, $criteria),
        ];
    }

    /**
     * Those that are late are among those that wait. The nearest deadline is
     * the next one to come: a late one has its own count.
     *
     * @return array{reports_pending_rating: int, nearest_rating_due_at: ?string, reports_overdue_rating: int}
     */
    private function ratings(User $viewer, DashboardCriteria $criteria): array
    {
        $unrated = DailyReport::query()
            ->visibleTo($viewer)
            ->whereNull('rated_at')
            ->whereHas('session', fn (Builder $session) => $session
                ->when($criteria->repId !== null, fn (Builder $query) => $query->where('rep_id', $criteria->repId))
                ->when($criteria->governorateId !== null, fn (Builder $query) => $query
                    ->whereHas('rep.governorates', fn (Builder $governorates) => $governorates->whereKey($criteria->governorateId))))
            ->orderBy('received_at')
            ->get(['id', 'received_at']);
        // The earlier one arrived, the sooner it is due.
        $overdue = 0;
        $nearest = null;

        foreach ($unrated as $report) {
            $deadline = $report->ratingDeadline();

            if (now()->lessThanOrEqualTo($deadline)) {
                $nearest = $deadline;

                break;
            }

            $overdue++;
        }

        return [
            'reports_pending_rating' => $unrated->count(),
            'nearest_rating_due_at' => $nearest?->toIso8601ZuluString(),
            'reports_overdue_rating' => $overdue,
        ];
    }

    /**
     * Those whose decision is the viewer's, as in `GET /leaves?scope=to_decide`.
     */
    private function pendingLeaves(User $viewer, DashboardCriteria $criteria): int
    {
        return Leave::query()
            ->decidableBy($viewer)
            ->where('leaves.status', LeaveStatus::Pending)
            ->where('leaves.user_id', '!=', $viewer->id)
            ->when($criteria->repId !== null, fn (Builder $query) => $query->where('leaves.user_id', $criteria->repId))
            ->when($criteria->governorateId !== null, fn (Builder $query) => $query
                ->whereHas('employee.governorates', fn (Builder $governorates) => $governorates->whereKey($criteria->governorateId)))
            ->count();
    }

    /**
     * The same counts as the attendance report's.
     *
     * @return array{short_days: int, absences: int, auto_closed: int, since: string}
     */
    private function attendanceAlerts(User $viewer, DashboardCriteria $criteria): array
    {
        $yesterday = CarbonImmutable::parse($this->calendar->today())->subDay()->toDateString();
        $since = $this->calendar->nthWorkDayBackFrom($yesterday, self::ALERT_WORK_DAYS);
        $worked = $this->workedDays->byRep($viewer, $since, $yesterday, $criteria->repId, $criteria->governorateId);

        return [
            'short_days' => array_sum(array_column($worked, 'short')),
            'absences' => $this->attendance->absences($viewer, $since, $yesterday, $criteria->repId, $criteria->governorateId)?->count() ?? 0,
            'auto_closed' => array_sum(array_column($worked, 'auto_closed')),
            'since' => $since,
        ];
    }
}
