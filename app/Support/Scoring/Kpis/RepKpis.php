<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Kpi;
use App\Enums\VisitVerification;
use App\Models\AttendanceSession;
use App\Models\DailyReport;
use App\Models\Visit;
use App\Support\AttendanceRows;
use App\Support\BusinessCalendar;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use App\Support\WorkedDays;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final readonly class RepKpis implements RoleKpis
{
    public function __construct(
        private AttendanceRows $attendance,
        private WorkedDays $workedDays,
        private DailyReports $reports,
        private BusinessCalendar $calendar,
    ) {}

    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        $visits = $this->visits($period);
        $most = max([0, ...array_map(fn (int $id): int => $visits[$id]['all'] ?? 0, $users->modelKeys())]);
        $planned = $this->plannedVisits($period);
        $worked = $this->workedDays->byRep(null, $period->firstDay, $period->lastFullDay);
        $absences = $this->absences($period);
        $reports = $this->reports->of($period)->groupBy('session.rep_id');
        $measures = [];

        foreach ($users as $rep) {
            $workDays = ($worked[$rep->id]['present'] ?? 0) + ($absences[$rep->id] ?? 0);
            $made = $visits[$rep->id] ?? ['all' => 0, 'of_full_days' => 0];
            $ofRep = $reports->get($rep->id, new Collection);
            $ratings = $ofRep->whereNotNull('rating_score')->map(fn (DailyReport $report): float => (float) $report->rating_score?->value);

            $measures[$rep->id] = [
                // Someone on leave all month had no visits to make.
                Kpi::ConfirmedVisits->value => $most > 0 && ($workDays > 0 || $made['all'] > 0)
                    ? new Measure($made['all'], $made['all'] / $most * 100)
                    : null,
                Kpi::PlannedVisits->value => Measure::share($made['of_full_days'], $planned[$rep->id] ?? 0),
                Kpi::Attendance->value => Measure::share($worked[$rep->id]['full'] ?? 0, $workDays),
                Kpi::SupervisorRating->value => Measure::average(array_values($ratings->all())),
                Kpi::ReportsOnTime->value => Measure::share($this->daysReportedOnTime($ofRep), $workDays),
            ];
        }

        return $measures;
    }

    /**
     * The visits that ended and are not in doubt: a flagged one counts once
     * monitoring confirms it.
     *
     * @return array<int, array{all: int, of_full_days: int}> By the representative's id. The second leaves today out, as its plan is.
     */
    private function visits(ScoringPeriod $period): array
    {
        return Visit::query()
            ->whereNotNull('ended_at')
            ->whereIn('verification_status', [VisitVerification::Ok, VisitVerification::Confirmed])
            ->where('started_at', '>=', $period->start)
            ->where('started_at', '<', $period->end)
            ->toBase()
            ->groupBy('rep_id')
            ->selectRaw('rep_id, COUNT(*) AS made, SUM(started_at < ?) AS of_full_days', [$this->calendar->endOfDay($period->lastFullDay)])
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->rep_id => ['all' => (int) $row->made, 'of_full_days' => (int) $row->of_full_days]])
            ->all();
    }

    /**
     * @return array<int, int> By the representative's id.
     */
    private function plannedVisits(ScoringPeriod $period): array
    {
        return AttendanceSession::query()
            ->whereBetween('work_date', [$period->firstDay, $period->lastFullDay])
            ->toBase()
            ->groupBy('rep_id')
            ->selectRaw('rep_id, SUM(planned_visits) AS planned')
            ->pluck('planned', 'rep_id')
            ->map(fn (mixed $planned): int => (int) $planned)
            ->all();
    }

    /**
     * @return array<int, int> By the representative's id.
     */
    private function absences(ScoringPeriod $period): array
    {
        $days = $this->attendance->absences(null, $period->firstDay, $period->lastFullDay);

        return $days === null ? [] : DB::query()->fromSub($days, 'absences')
            ->groupBy('rep_id')
            ->selectRaw('rep_id, COUNT(*) AS days')
            ->pluck('days', 'rep_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * A day with two sessions counts once, and one off does not count.
     *
     * @param  Collection<int, DailyReport>  $reports
     */
    private function daysReportedOnTime(Collection $reports): int
    {
        return $reports
            ->filter(fn (DailyReport $report): bool => $report->isOnTime() && ! $this->calendar->isDayOff($report->session->work_date))
            ->unique('session.work_date')
            ->count();
    }
}
