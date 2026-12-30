<?php

namespace App\Support\PeriodicReports;

use App\Enums\PlanMetric;
use App\Http\Resources\PlanTargetResource;
use App\Http\Resources\UserRefResource;
use App\Models\PeriodicReport;
use App\Models\PeriodicReportVersion;
use App\Models\PlanRow;
use App\Models\ReportProblem;

/**
 * The sections of a report as they are now, for its draft and for the version
 * made when it is sent: what was written beside its figures.
 *
 * @phpstan-import-type Figures from PeriodicReportVersion
 */
final readonly class ReportSections
{
    public const array NAMES = [
        'executive_summary', 'overdue_work', 'problems', 'risks', 'needs_from_management', 'needs_from_departments',
        'cooperation', 'team_evaluation', 'head_evaluation', 'next_period_plan', 'next_period_targets',
    ];

    /**
     * What each word of the scale weighs in the level of a risk.
     */
    private const array RISK_SCALE = ['LOW' => 1, 'MEDIUM' => 2, 'HIGH' => 3];

    public function __construct(
        private ReportFigures $figures,
        private OverdueWork $overdue,
        private NextTargets $nextTargets,
        private ReportAuthors $authors,
    ) {}

    /**
     * @param  ?Figures  $figures  Worked out when left out.
     * @return array<string, mixed>
     */
    public function of(PeriodicReport $report, ?array $figures = null): array
    {
        $figures ??= $this->figures->of($report);
        $content = $report->content;

        return [
            'executive_summary' => [
                'summary' => $content['summary'] ?? null,
                'achievements' => $content['achievements'] ?? null,
                'failures' => $this->failures($report, $figures['targets']),
            ],
            'overdue_work' => $this->overdueWork($report),
            'problems' => $this->problems($report),
            'risks' => array_map(fn (array $risk): array => [...$risk, 'level' => self::riskLevel($risk['probability'], $risk['impact'])], $content['risks'] ?? []),
            'needs_from_management' => $content['needs_from_management'] ?? null,
            'needs_from_departments' => $content['needs_from_departments'] ?? [],
            'cooperation' => $content['cooperation'] ?? null,
            'team_evaluation' => $this->teamEvaluation($report, $figures['team']),
            'head_evaluation' => [
                'plan_achievement_pct' => $this->planAchievement($figures['targets']),
                'overall' => $content['head_evaluation']['overall'] ?? null,
                'score_100' => $content['head_evaluation']['score_100'] ?? null,
                'system_score' => $figures['system_score'],
            ],
            'next_period_plan' => $content['next_period_plan'] ?? [],
            'next_period_targets' => array_map(
                fn (array $line): PlanTargetResource => new PlanTargetResource($line['row'], (float) $line['target'], null),
                $this->nextTargets->of($report),
            ),
        ];
    }

    /**
     * The rows of the plan that fell short, in the order of the report. What is
     * not recorded yet did not fail.
     *
     * @param  list<array{row_id: int, target: float, actual: int|float|null}>  $targets
     * @return list<array{row: PlanRow, target: float, actual: int|float}>
     */
    public function shortfalls(array $targets): array
    {
        $rows = PlanRow::query()->with(PlanRow::RELATIONS)->findMany(array_column($targets, 'row_id'))->keyBy('id');
        $short = [];

        foreach ($targets as ['row_id' => $id, 'target' => $target, 'actual' => $actual]) {
            if ($actual !== null && $actual < $target) {
                $short[] = ['row' => $rows[$id], 'target' => $target, 'actual' => $actual];
            }
        }

        return $short;
    }

    public static function riskLevel(?string $probability, ?string $impact): ?string
    {
        if ($probability === null || $impact === null) {
            return null;
        }

        return match (self::RISK_SCALE[$probability] * self::RISK_SCALE[$impact]) {
            1, 2 => 'LOW',
            3, 4 => 'MEDIUM',
            6 => 'HIGH',
            default => 'CRITICAL',
        };
    }

    /**
     * @param  list<array{row_id: int, target: float, actual: int|float|null}>  $targets
     * @return list<array{target: PlanTargetResource, reason: ?string}>
     */
    private function failures(PeriodicReport $report, array $targets): array
    {
        return array_map(fn (array $line): array => [
            'target' => new PlanTargetResource($line['row'], $line['target'], $line['actual']),
            'reason' => $report->content['failure_reasons'][$line['row']->identity()] ?? null,
        ], $this->shortfalls($targets));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function overdueWork(PeriodicReport $report): array
    {
        $rows = [];

        foreach ($this->overdue->of($report) as $key => $row) {
            $rows[] = [...$row, ...($report->content['overdue_work'][$key] ?? []) + ['reason' => null, 'action' => null, 'new_due' => null]];
        }

        return $rows;
    }

    /**
     * @return list<array{id: int, text: string, status: string, origin_report_id: int}>
     */
    private function problems(PeriodicReport $report): array
    {
        return array_values(ReportProblem::query()->of($report)->get()->map(fn (ReportProblem $problem): array => [
            'id' => $problem->id,
            'text' => $problem->text,
            'status' => $problem->closed_in_report_id === null ? 'OPEN' : 'CLOSED',
            'origin_report_id' => $problem->origin_report_id,
        ])->all());
    }

    /**
     * Null when nobody reports to the author.
     *
     * @param  array<int, array{tasks: array{int, int}, commitment: array{int, int}}>  $figures
     * @return ?list<array<string, mixed>>
     */
    private function teamEvaluation(PeriodicReport $report, array $figures): ?array
    {
        $rows = [];

        foreach ($this->authors->team($report)->orderBy('name')->orderBy('id')->get() as $user) {
            $rows[] = [
                'user' => new UserRefResource($user),
                'tasks_auto' => self::share($figures[$user->id]['tasks'] ?? [0, 0]),
                'commitment_auto' => self::share($figures[$user->id]['commitment'] ?? [0, 0]),
                ...($report->content['team_evaluation'][$user->id] ?? []) + ['quality' => null, 'productivity' => null, 'overall' => null],
            ];
        }

        return $rows === [] ? null : $rows;
    }

    /**
     * The one figure a department is measured by: the value sold, or the visits.
     *
     * @param  list<array{row_id: int, target: float, actual: int|float|null}>  $targets
     */
    private function planAchievement(array $targets): ?float
    {
        if ($targets === []) {
            return null;
        }

        $main = PlanRow::query()->whereIn('metric', [PlanMetric::SalesValue, PlanMetric::Visits])->whereKey(array_column($targets, 'row_id'))->pluck('id')->all();
        $lines = array_filter($targets, fn (array $line): bool => in_array($line['row_id'], $main, true));
        $target = array_sum(array_column($lines, 'target'));

        return $target > 0 ? round(array_sum(array_column($lines, 'actual')) / $target * 100, 2) : null;
    }

    /**
     * @param  array{int, int}  $counts  The part, and the whole.
     */
    private static function share(array $counts): ?float
    {
        return $counts[1] > 0 ? round($counts[0] / $counts[1] * 100, 2) : null;
    }
}
