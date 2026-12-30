<?php

namespace App\Support\Dashboards;

use App\Enums\Department;
use App\Enums\MonthState;
use App\Enums\PlanMetric;
use App\Http\Resources\ItemRefResource;
use App\Http\Resources\UserResource;
use App\Models\MonthlyScore;
use App\Models\PlanTarget;
use App\Models\User;
use App\Support\Money;
use App\Support\PendingDecisions\PendingDecisions;
use App\Support\Plans\PlanActuals;
use App\Support\Plans\PlanInForce;
use App\Support\Scoring\MonthScores;
use Illuminate\Database\Eloquent\Collection;

/**
 * The executive's month, to follow and not to rate by. The expenses are empty
 * until BE-47 is built.
 */
final readonly class ExecutiveDashboard
{
    public function __construct(
        private MonthStatus $months,
        private PendingDecisions $decisions,
        private TaskCompletion $tasks,
        private MonthScores $scores,
        private PlanActuals $actuals,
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
        $plan = PlanInForce::of(Department::Sales, $month);
        $pending = $this->decisions->summaryFor($viewer);

        return [
            'month' => $month,
            'task_completion' => $taskCompletion,
            'lowest_by_tasks' => $this->tasks->lowestByGroup($taskCompletion, $month),
            'lowest_by_score' => $this->lowest($scores),
            'item_targets' => $this->itemTargets($plan, $month),
            'agent_targets' => $this->agentTargets($plan, $month),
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
     * @return list<array<string, mixed>>
     */
    private function itemTargets(PlanInForce $plan, string $month): array
    {
        $targets = $plan->targets(PlanMetric::ItemSalesValue);

        if ($targets->isEmpty()) {
            return [];
        }

        $sales = $this->actuals->itemSales($month);

        return array_values($targets
            ->load('row.item')
            ->map(fn (PlanTarget $target): array => [
                'item' => $target->row->item === null ? null : new ItemRefResource($target->row->item),
                ...$this->amounts(Money::of($target->target), $sales[$target->row->item_id] ?? Money::of(0)),
            ])
            ->all());
    }

    /**
     * All that an agent sold against the sum of their targets, whatever the
     * region.
     *
     * @return list<array<string, mixed>>
     */
    private function agentTargets(PlanInForce $plan, string $month): array
    {
        $targets = $plan->targets(PlanMetric::SalesValue);

        if ($targets->isEmpty()) {
            return [];
        }

        $sales = collect($this->actuals->sales($month))->groupBy('agent_id');

        return array_values($targets
            ->load('row.agent.governorates')
            ->groupBy(fn (PlanTarget $target): int => (int) $target->row->agent_id)
            ->map(function (Collection $ofAgent, int $agentId) use ($sales): array {
                $agent = $ofAgent->first()?->row->agent;

                return [
                    'agent' => $agent === null ? null : [...$agent->only(['id', 'name']), 'governorates' => UserResource::governorates($agent)],
                    ...$this->amounts(
                        Money::sum($ofAgent->map(fn (PlanTarget $target): Money => Money::of($target->target))->all()),
                        Money::sum($sales->get($agentId)?->pluck('value')->all() ?? []),
                    ),
                ];
            })
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function amounts(Money $target, Money $actual): array
    {
        return [
            'target' => $target,
            'actual' => $actual,
            'achievement_pct' => Target::of($target->toChartValue(), $actual->toChartValue())['achievement_pct'],
            'target_value' => $target->toChartValue(),
            'actual_value' => $actual->toChartValue(),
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
