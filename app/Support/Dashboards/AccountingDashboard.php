<?php

namespace App\Support\Dashboards;

use App\Enums\DashboardKind;
use App\Enums\LeaveStatus;
use App\Models\Leave;
use App\Models\User;
use App\Support\Expenses\MonthBudget;
use App\Support\Receivables;

/**
 * A month's money and its closing. What is owed is as of today.
 */
final readonly class AccountingDashboard implements Dashboard
{
    public function __construct(
        private SalesFigures $sales,
        private Receivables $receivables,
        private MonthStatus $months,
        private MonthBudget $budget,
    ) {}

    public function kind(): DashboardKind
    {
        return DashboardKind::Accounting;
    }

    public function filters(): array
    {
        return ['month', 'agent_id', 'governorate_id'];
    }

    public function figures(User $viewer, DashboardCriteria $criteria): array
    {
        $owed = $this->receivables->total($this->sales->deliveries($viewer, $criteria), $criteria->firstDay(), $criteria->lastDay());

        return [
            'month' => $criteria->month,
            'month_status' => $this->months->of($criteria->month),
            'fifth_work_day' => $this->months->fifthWorkDay($criteria->month),
            'missing_expenses_count' => $this->budget->missing($criteria->month)->count(),
            'collected_value_month' => $this->sales->collectedValue($viewer, $criteria),
            'deliveries_value_month' => $this->sales->deliveredValue($viewer, $criteria),
            'unpaid_value' => $owed['unpaid_value'],
            'overdue_value' => $owed['overdue_value'],
            // Everyone's, to follow and not to decide, whatever the filters.
            'leaves_pending_count' => Leave::query()->where('status', LeaveStatus::Pending)->count(),
        ];
    }
}
