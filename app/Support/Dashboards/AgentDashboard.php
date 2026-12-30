<?php

namespace App\Support\Dashboards;

use App\Enums\DashboardKind;
use App\Enums\SettingGroup;
use App\Enums\TransferStatus;
use App\Models\Agent;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Transfer;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Receivables;
use App\Support\Stock\Balances;
use Carbon\CarbonImmutable;

/**
 * An agency's own month. What is owed, in stock or on its way is as of today.
 */
final readonly class AgentDashboard implements Dashboard
{
    public function __construct(
        private SalesFigures $sales,
        private Receivables $receivables,
        private BusinessCalendar $calendar,
    ) {}

    public function kind(): DashboardKind
    {
        return DashboardKind::Agent;
    }

    public function filters(): array
    {
        return ['month'];
    }

    public function figures(User $viewer, DashboardCriteria $criteria): array
    {
        // Named and not left to the data scope: an account without an agency,
        // whose role IT opened the board to, would see them all.
        $agentId = $viewer->agent_id ?? 0;
        $criteria = new DashboardCriteria($criteria->month, agentId: $agentId);
        $owed = $this->receivables->total($this->sales->deliveries($viewer, $criteria), $criteria->firstDay(), $criteria->lastDay());
        $stores = Location::query()->where('agent_id', $agentId)->select('id');
        $alertDays = (int) Setting::valuesOf(SettingGroup::General)['expiry_alert_days'];

        return [
            'month' => $criteria->month,
            'sales_estimate_month' => $this->sales->deliveredValue($viewer, $criteria),
            'new_customers_month' => $this->sales->newCustomers($viewer, $criteria),
            'unpaid_value' => $owed['unpaid_value'],
            'overdue_value' => $owed['overdue_value'],
            'overdue_deliveries' => $owed['overdue_deliveries'],
            'due_soon_count' => $owed['due_soon_count'],
            'collection_rate_pct_month' => $this->receivables->rate($owed['paid_value'], $owed['due_value']),
            'transfers_in_transit' => Transfer::query()->whereIn('to_location_id', clone $stores)->where('status', TransferStatus::InTransit)->count(),
            'returns_pending' => $this->sales->pendingReturns($viewer, $criteria),
            'stock_total' => Agent::query()->withStockTotal()->find($agentId)->stock_total ?? 0,
            'expiring_quantity' => (int) Balances::expiringBy(CarbonImmutable::parse($this->calendar->today())->addDays($alertDays)->toDateString())
                ->whereIn('s.location_id', $stores)
                ->sum('s.quantity'),
        ];
    }
}
