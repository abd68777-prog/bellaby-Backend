<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Kpi;
use App\Models\Delivery;
use App\Support\Dashboards\CustomerActivity;
use App\Support\Receivables;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Collection;

/**
 * Those with a target come with the plans (BE-45), the manager's own visits
 * with BE-36, and the quality of the reports with BE-44.
 */
final readonly class SalesManagerKpis implements RoleKpis
{
    public function __construct(
        private Receivables $receivables,
        private CustomerActivity $activity,
    ) {}

    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        $owed = $this->receivables->total(Delivery::query(), $period->firstDay, $period->lastFullDay);
        $customers = $this->activity->byGovernorate(Delivery::query(), $period->toDashboardCriteria());

        return array_fill_keys($users->modelKeys(), [
            Kpi::Collection->value => Measure::share($owed['paid_value']->toChartValue(), $owed['due_value']->toChartValue()),
            Kpi::RepeatOrders->value => Measure::share(array_sum(array_column($customers, 'returning')), array_sum(array_column($customers, 'active'))),
        ]);
    }
}
