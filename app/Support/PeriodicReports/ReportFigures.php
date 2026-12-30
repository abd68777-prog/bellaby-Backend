<?php

namespace App\Support\PeriodicReports;

use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Enums\SystemRole;
use App\Models\PeriodicReport;
use App\Models\PeriodicReportVersion;
use App\Models\PlanRow;
use App\Models\PlanTarget;
use App\Models\User;
use App\Support\AttendanceRows;
use App\Support\BusinessCalendar;
use App\Support\Dashboards\TaskCompletion;
use App\Support\Plans\PlanActuals;
use App\Support\Plans\PlanInForce;
use App\Support\Scoring\MonthScores;
use App\Support\WorkedDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The figures of a report as they are now. Those of a quarter and a year are
 * added up from its approved monthly reports, and worked out for a month whose
 * report is not approved yet.
 *
 * @phpstan-import-type Figures from PeriodicReportVersion
 *
 * @phpstan-type TeamFigures array<int, array{tasks: array{int, int}, commitment: array{int, int}}>
 * @phpstan-type TargetFigure array{row_id: int, target: float, actual: int|float|null}
 */
final readonly class ReportFigures
{
    public function __construct(
        private ReportAuthors $authors,
        private PlanActuals $actuals,
        private TaskCompletion $tasks,
        private ReportTimeliness $timeliness,
        private AttendanceRows $attendance,
        private WorkedDays $workedDays,
        private MonthScores $scores,
        private BusinessCalendar $calendar,
    ) {}

    /**
     * @return Figures
     */
    public function of(PeriodicReport $report): array
    {
        return ['targets' => $this->targets($report), 'team' => $this->team($report), 'system_score' => $this->systemScore($report)];
    }

    /**
     * What the plan asked for in the period, a line for each thing it counts.
     *
     * @return list<TargetFigure>
     */
    public function targets(PeriodicReport $report): array
    {
        if (! $report->hasTargets()) {
            return [];
        }

        if ($report->kind->isOfSeveralMonths()) {
            $approved = $this->approvedMonths($report);

            return $this->sumTargets(array_map(
                fn (string $month): array => $approved[$month]['targets'] ?? $this->targetsIn($report, $month),
                $this->monthsOf($report),
            ));
        }

        return $report->kind === ReportKind::Monthly ? $this->targetsIn($report, $report->month()) : [];
    }

    /**
     * How many of the tasks due were done in time, and how far each kept to
     * what was asked of them: a representative the work days, others the reports.
     *
     * @return TeamFigures By the user's id.
     */
    public function team(PeriodicReport $report): array
    {
        $team = $this->authors->team($report)->with('roles')->get();

        if ($team->isEmpty()) {
            return [];
        }

        if (! $report->kind->isOfSeveralMonths()) {
            return $this->teamBetween($team, $report->period_start->toDateString(), $report->period_end->toDateString());
        }

        $approved = $this->approvedMonths($report);
        $sums = [];

        foreach ($this->monthsOf($report) as $month) {
            $figures = $approved[$month]['team']
                ?? $this->teamBetween($team, "{$month}-01", CarbonImmutable::parse("{$month}-01")->endOfMonth()->toDateString());

            foreach ($team as $user) {
                foreach (['tasks', 'commitment'] as $figure) {
                    foreach ([0, 1] as $part) {
                        $sums[$user->id][$figure][$part] = ($sums[$user->id][$figure][$part] ?? 0) + ($figures[$user->id][$figure][$part] ?? 0);
                    }
                }
            }
        }

        return $sums;
    }

    /**
     * The author's points of the month, or of its months on average.
     */
    public function systemScore(PeriodicReport $report): ?float
    {
        if (! $report->isMandatory()) {
            return null;
        }

        $approved = $report->kind->isOfSeveralMonths() ? $this->approvedMonths($report) : [];
        $scores = array_filter(array_map(
            fn (string $month): ?float => $approved[$month]['system_score'] ?? $this->scoreIn($report, $month),
            $this->monthsOf($report),
        ), fn (?float $score): bool => $score !== null);

        return $scores === [] ? null : round(array_sum($scores) / count($scores), 2);
    }

    /**
     * @return list<string> Y-m.
     */
    private function monthsOf(PeriodicReport $report): array
    {
        for ($months = [], $at = $report->period_start; $at->lessThanOrEqualTo($report->period_end); $at = $at->addMonth()) {
            $months[] = $at->format('Y-m');
        }

        return $months;
    }

    /**
     * What its monthly reports were approved with.
     *
     * @return array<string, Figures> By month.
     */
    private function approvedMonths(PeriodicReport $report): array
    {
        return PeriodicReport::query()
            ->alongside($report)
            ->where('kind', ReportKind::Monthly)
            ->where('status', ReportStatus::Approved)
            ->whereBetween('period_start', [$report->period_start->toDateString(), $report->period_end->toDateString()])
            ->with('latestVersion')
            ->get()
            ->mapWithKeys(fn (PeriodicReport $monthly): array => $monthly->latestVersion === null ? [] : [$monthly->month() => $monthly->latestVersion->figures])
            ->all();
    }

    /**
     * @return list<TargetFigure>
     */
    private function targetsIn(PeriodicReport $report, string $month): array
    {
        $plan = PlanInForce::of($report->department, $month);
        $actuals = $this->actuals->of($plan->rows(), $month);

        return array_values($plan->targets()->map(fn (PlanTarget $target): array => [
            'row_id' => $target->plan_row_id,
            'target' => (float) $target->target,
            'actual' => $actuals[$target->plan_row_id] ?? null,
        ])->all());
    }

    /**
     * Each month has rows of its own: those that count the same thing are one.
     *
     * @param  list<list<TargetFigure>>  $months
     * @return list<TargetFigure>
     */
    private function sumTargets(array $months): array
    {
        $lines = array_merge(...$months);
        $rows = PlanRow::query()->findMany(array_column($lines, 'row_id'))->keyBy('id');
        $sums = [];

        foreach ($lines as $line) {
            $key = $rows[$line['row_id']]->identity();
            $sum = $sums[$key] ?? null;
            $sums[$key] = [
                'row_id' => $line['row_id'],
                'target' => round(($sum['target'] ?? 0) + $line['target'], 2),
                'actual' => $line['actual'] === null && ($sum['actual'] ?? null) === null ? null : round(($sum['actual'] ?? 0) + ($line['actual'] ?? 0), 2),
            ];
        }

        return array_values($sums);
    }

    /**
     * @param  iterable<User>  $team  With their roles.
     * @param  string  $from  Y-m-d.
     * @param  string  $to  Y-m-d, included.
     * @return TeamFigures
     */
    private function teamBetween(iterable $team, string $from, string $to): array
    {
        [$start, $end] = [$this->calendar->startOfDay($from), $this->calendar->endOfDay($to)];
        $tasks = $this->tasks->counts($start, $end);
        $reports = $this->timeliness->counts($start, $end);
        $days = $this->attendanceBetween($from, $to);
        $figures = [];

        foreach ($team as $user) {
            $figures[$user->id] = [
                // One waiting for review says nothing yet, as in the scores.
                'tasks' => [(int) ($tasks[$user->id]->on_time ?? 0), (int) ($tasks[$user->id]->due ?? 0) - (int) ($tasks[$user->id]->in_review ?? 0)],
                'commitment' => $user->hasRole(SystemRole::Rep)
                    ? $days[$user->id] ?? [0, 0]
                    : [$reports[$user->id]['on_time'] ?? 0, $reports[$user->id]['due'] ?? 0],
            ];
        }

        return $figures;
    }

    /**
     * The full days out of the work days of each representative.
     *
     * @return array<int, array{int, int}>
     */
    private function attendanceBetween(string $from, string $to): array
    {
        $to = min($to, CarbonImmutable::parse($this->calendar->today())->subDay()->toDateString());

        if ($to < $from) {
            return [];
        }

        $worked = $this->workedDays->byRep(null, $from, $to);
        $absences = $this->attendance->absences(null, $from, $to);
        $absent = $absences === null ? [] : DB::query()->fromSub($absences, 'absences')
            ->groupBy('rep_id')
            ->selectRaw('rep_id, COUNT(*) AS days')
            ->pluck('days', 'rep_id')
            ->all();
        $days = [];

        foreach (array_keys($worked + $absent) as $repId) {
            $days[$repId] = [$worked[$repId]['full'] ?? 0, ($worked[$repId]['present'] ?? 0) + (int) ($absent[$repId] ?? 0)];
        }

        return $days;
    }

    private function scoreIn(PeriodicReport $report, string $month): ?float
    {
        $total = $this->scores->of($month)->firstWhere('user_id', $report->author_id)?->total;

        return $total === null ? null : (float) $total;
    }
}
