<?php

namespace App\Support\Plans;

use App\Enums\Department;
use App\Enums\PlanMetric;
use App\Models\MonthlyPlan;
use App\Models\PlanRow;
use App\Models\PlanTarget;
use Illuminate\Database\Eloquent\Collection;

/**
 * The targets a department works by in a month, for its board and its scores.
 */
final readonly class PlanInForce
{
    /**
     * @param  Collection<int, PlanTarget>  $targets  With their rows.
     */
    private function __construct(public bool $exists, private Collection $targets) {}

    public static function of(Department $department, string $month): self
    {
        $plan = MonthlyPlan::findFor($department, $month)?->load('current.standingTargets.row');

        return new self($plan !== null, $plan->current->standingTargets ?? new Collection);
    }

    /**
     * Those of all metrics when none is named.
     *
     * @return Collection<int, PlanTarget>
     */
    public function targets(PlanMetric ...$metrics): Collection
    {
        return $this->targets->filter(fn (PlanTarget $target): bool => $metrics === [] || in_array($target->row->metric, $metrics, true));
    }

    /**
     * What its rows add up to. Null when it has none.
     */
    public function total(PlanMetric $metric, ?int $agentId = null): ?float
    {
        $targets = $this->targets($metric)->when($agentId !== null, fn (Collection $targets) => $targets->filter(fn (PlanTarget $target): bool => $target->row->agent_id === $agentId));

        return $targets->isEmpty() ? null : round((float) $targets->sum(fn (PlanTarget $target): float => (float) $target->target), 2);
    }

    /**
     * Those of all metrics when none is named.
     *
     * @return Collection<int, PlanRow>
     */
    public function rows(PlanMetric ...$metrics): Collection
    {
        return new Collection($this->targets(...$metrics)->map(fn (PlanTarget $target): PlanRow => $target->row)->values()->all());
    }
}
