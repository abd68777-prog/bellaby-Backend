<?php

namespace App\Support\Dashboards;

use App\Auth\DataScope;
use App\Enums\DashboardKind;
use App\Enums\Department;
use App\Enums\PlanMetric;
use App\Models\MonthClosing;
use App\Models\User;
use App\Support\PendingDecisions\PendingDecisions;
use App\Support\Plans\PlanInForce;
use App\Support\Receivables;

/**
 * A month of sales. What is owed, stalled or waits is as of today.
 */
final readonly class SalesManagerDashboard implements Dashboard
{
    public function __construct(
        private SalesFigures $sales,
        private CustomerActivity $activity,
        private Receivables $receivables,
        private PendingDecisions $decisions,
    ) {}

    public function kind(): DashboardKind
    {
        return DashboardKind::SalesManager;
    }

    public function filters(): array
    {
        return ['month', 'agent_id', 'governorate_id'];
    }

    public function figures(User $viewer, DashboardCriteria $criteria): array
    {
        $deliveries = $this->sales->deliveries($viewer, $criteria);
        $plan = PlanInForce::of(Department::Sales, $criteria->month);
        // A plan names agents and regions: it has no target for one governorate.
        $hasTarget = $criteria->governorateId === null && ! DataScope::of($viewer)->isLimited();
        $target = fn (PlanMetric $metric): ?float => $hasTarget ? $plan->total($metric, $criteria->agentId) : null;
        $owed = $this->receivables->total($deliveries, $criteria->firstDay(), $criteria->lastDay());

        return [
            'month' => $criteria->month,
            'is_final' => MonthClosing::isClosed($criteria->month),
            'has_plan' => $plan->exists,
            'sales_value' => Target::of($target(PlanMetric::SalesValue), $this->sales->deliveredValue($viewer, $criteria)->toChartValue()),
            'new_customers' => Target::of($target(PlanMetric::NewCustomers), $this->sales->newCustomers($viewer, $criteria)),
            // The visits themselves come with BE-36.
            'manager_visits' => Target::of($target(PlanMetric::ManagerVisits), null),
            'collection_rate_pct' => $this->receivables->rate($owed['paid_value'], $owed['due_value']),
            'unpaid_value' => $owed['unpaid_value'],
            'overdue_value' => $owed['overdue_value'],
            'stalled_deliveries_count' => (clone $deliveries)->stalled()->count(),
            'reorder_rate_pct' => $this->activity->reorderRate($deliveries, $criteria),
            // The viewer's own, whatever the filters.
            'pending_decisions_count' => $this->decisions->countFor($viewer),
            'returns_pending_count' => $this->sales->pendingReturns($viewer, $criteria),
        ];
    }
}
