<?php

namespace App\Support\Dashboards;

use App\Enums\MonthState;
use App\Models\User;
use App\Support\Money;
use App\Support\PendingDecisions\PendingDecisions;

/**
 * The executive's month, to follow and not to rate by. The other lists are
 * empty until their tasks are built: the targets BE-45, the scores BE-46, and
 * the expenses BE-47.
 */
final readonly class ExecutiveDashboard
{
    public function __construct(
        private MonthStatus $months,
        private PendingDecisions $decisions,
        private TaskCompletion $tasks,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function figures(User $viewer, string $month): array
    {
        $status = $this->months->of($month);
        $isClosed = $status === MonthState::Closed;
        $taskCompletion = $this->tasks->byEmployee($month);
        $pending = $this->decisions->summaryFor($viewer);

        return [
            'month' => $month,
            'task_completion' => $taskCompletion,
            'lowest_by_tasks' => $this->tasks->lowestByGroup($taskCompletion, $month),
            'lowest_by_score' => [],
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
            'score_groups' => [],
            'pending_decisions' => [
                'count' => $pending['count'],
                'oldest_waiting_since' => $pending['oldest_waiting_since']?->toIso8601ZuluString(),
            ],
        ];
    }
}
