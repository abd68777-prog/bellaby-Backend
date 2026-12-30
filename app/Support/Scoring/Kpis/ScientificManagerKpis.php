<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Department;
use App\Enums\Kpi;
use App\Enums\PlanMetric;
use App\Models\PlanTarget;
use App\Support\Plans\PlanActuals;
use App\Support\Plans\PlanInForce;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Collection;

/**
 * No target makes up for another: each earns a hundred at the most before the
 * average.
 */
final readonly class ScientificManagerKpis implements RoleKpis
{
    public function __construct(private PlanActuals $actuals) {}

    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        $plan = PlanInForce::of(Department::ScientificOffice, $period->month);
        $actuals = $this->actuals->of($plan->rows(...PlanMetric::of(Department::ScientificOffice)), $period->month);
        $points = fn (PlanTarget $target): float => (float) Measure::share((float) $actuals[$target->plan_row_id], (float) $target->target)?->points;
        $visits = $plan->targets(PlanMetric::Visits)->first();
        $products = $plan->targets(PlanMetric::ItemDiscussions, PlanMetric::ItemSamples)->groupBy(fn (PlanTarget $target): int => (int) $target->row->item_id);

        return array_fill_keys($users->modelKeys(), [
            Kpi::VisitPlan->value => $visits === null ? null : Measure::share((float) $actuals[$visits->plan_row_id], (float) $visits->target),
            Kpi::TargetCategories->value => Measure::average(array_values($plan->targets(PlanMetric::CategoryVisits)->map($points)->all())),
            Kpi::ProductPlan->value => Measure::average(array_values($products->map(fn (Collection $targets): float => (float) $targets->map($points)->avg())->all())),
            Kpi::AllRepsPerformance->value => Measure::average(array_values($repTotals)),
        ]);
    }
}
