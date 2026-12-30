<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Department;
use App\Enums\Kpi;
use App\Enums\PlanMetric;
use App\Models\Delivery;
use App\Models\User;
use App\Support\Dashboards\CustomerActivity;
use App\Support\Money;
use App\Support\PeriodicReports\ReportTimeliness;
use App\Support\Plans\PlanActuals;
use App\Support\Plans\PlanInForce;
use App\Support\Receivables;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Collection;

/**
 * All the sales of the company count, those of an agent without a target too.
 * The manager's own visits come with BE-36.
 */
final readonly class SalesManagerKpis implements RoleKpis
{
    public function __construct(
        private Receivables $receivables,
        private CustomerActivity $activity,
        private PlanActuals $actuals,
        private ReportTimeliness $reports,
    ) {}

    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        $owed = $this->receivables->total(Delivery::query(), $period->firstDay, $period->lastFullDay);
        $customers = $this->activity->byGovernorate(Delivery::query(), $period->toDashboardCriteria());

        $plan = PlanInForce::of(Department::Sales, $period->month);
        $sold = Money::sum(array_column($this->actuals->sales($period->month), 'value'));
        $newCustomers = array_sum(array_column($this->actuals->newCustomers($period->month), 'actual'));

        $quality = $this->reports->quality($period->start, $period->end);
        $ofDepartment = [
            Kpi::Sales->value => Measure::share($sold->toChartValue(), $plan->total(PlanMetric::SalesValue) ?? 0),
            Kpi::NewCustomers->value => Measure::share($newCustomers, $plan->total(PlanMetric::NewCustomers) ?? 0),
            Kpi::Collection->value => Measure::share($owed['paid_value']->toChartValue(), $owed['due_value']->toChartValue()),
            Kpi::RepeatOrders->value => Measure::share(array_sum(array_column($customers, 'returning')), array_sum(array_column($customers, 'active'))),
        ];

        return $users->mapWithKeys(fn (User $user): array => [$user->id => [
            ...$ofDepartment,
            Kpi::ReportQuality->value => isset($quality[$user->id]) ? Measure::share($quality[$user->id]['at_once'], $quality[$user->id]['approved']) : null,
        ]])->all();
    }
}
