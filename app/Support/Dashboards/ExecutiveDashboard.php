<?php

namespace App\Support\Dashboards;

use App\Enums\MonthState;
use App\Models\MonthlyScore;
use App\Models\User;
use App\Support\Money;
use App\Support\PendingDecisions\PendingDecisions;
use App\Support\Scoring\MonthScores;
use Illuminate\Database\Eloquent\Collection;

/**
 * The executive's month, to follow and not to rate by. The other lists are
 * empty until their tasks are built: the targets BE-45, and the expenses BE-47.
 */
final readonly class ExecutiveDashboard
{
    public function __construct(
        private MonthStatus $months,
        private PendingDecisions $decisions,
        private TaskCompletion $tasks,
        private MonthScores $scores,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function figures(User $viewer, string $month): array
    {
        $status = $this->months->of($month);
        $isClosed = $status === MonthState::Closed;
        $taskCompletion = $this->tasks->byEmployee($month);
        $scores = $this->scores->of($month)->whereNotNull('comparison_group_id')->whereNotNull('total');
        $pending = $this->decisions->summaryFor($viewer);

        return [
            'month' => $month,
            'task_completion' => $taskCompletion,
            'lowest_by_tasks' => $this->tasks->lowestByGroup($taskCompletion, $month),
            'lowest_by_score' => $this->lowest($scores),
            'item_targets' => [],
            'agent_targets' => [],
            'expenses' => [
                'month' => $month,
                'lines' => [],
                'total_budget' => Money::of(0),
                'total_actual' => Money::of(0),
                'total_ratio_pct' => null,
                'locked' => $isClosed,
            ],
            'is_final' => $isClosed,
            'month_status' => $status,
            'score_groups' => $this->groups($scores),
            'pending_decisions' => [
                'count' => $pending['count'],
                'oldest_waiting_since' => $pending['oldest_waiting_since']?->toIso8601ZuluString(),
            ],
        ];
    }

    /**
     * Whoever scored the least in each group, all of them when several did.
     *
     * @param  Collection<int, MonthlyScore>  $scores  The highest of each group first.
     * @return list<array<string, mixed>>
     */
    private function lowest(Collection $scores): array
    {
        return array_values($scores
            ->groupBy('comparison_group_id')
            ->flatMap(fn (Collection $members): Collection => $members->where('total', $members->last()?->total))
            ->map(fn (MonthlyScore $score): array => [
                'group' => ['id' => $score->comparison_group_id, 'name' => $score->comparison_group_name],
                'user' => $score->user->only(['id', 'name']),
                'total' => (float) $score->total,
            ])
            ->all());
    }

    /**
     * @param  Collection<int, MonthlyScore>  $scores  The highest of each group first.
     * @return list<array<string, mixed>>
     */
    private function groups(Collection $scores): array
    {
        return array_values($scores
            ->groupBy('comparison_group_id')
            ->map(fn (Collection $members): array => [
                'group' => ['id' => $members->first()?->comparison_group_id, 'name' => $members->first()?->comparison_group_name],
                'scores' => array_values($members->map(fn (MonthlyScore $score): array => [
                    'user' => $score->user->only(['id', 'name']),
                    'total' => (float) $score->total,
                    'has_deduction' => $score->has_deduction,
                ])->all()),
            ])
            ->all());
    }
}
