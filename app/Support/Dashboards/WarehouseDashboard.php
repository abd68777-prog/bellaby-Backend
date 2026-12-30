<?php

namespace App\Support\Dashboards;

use App\Enums\AgentReturnStatus;
use App\Enums\DashboardKind;
use App\Enums\LocationType;
use App\Enums\ReturnStatus;
use App\Enums\SampleRequestStatus;
use App\Enums\SettingGroup;
use App\Enums\StockCountStatus;
use App\Enums\WithdrawStatus;
use App\Models\AgentReturn;
use App\Models\DamageReport;
use App\Models\Location;
use App\Models\SampleRequest;
use App\Models\Setting;
use App\Models\StockCount;
use App\Models\Task;
use App\Models\Transfer;
use App\Models\User;
use App\Models\WithdrawRequest;
use App\Support\BusinessCalendar;
use App\Support\Stock\Balances;
use App\Support\Stock\LowStock;
use Carbon\CarbonImmutable;

/**
 * The work of the warehouses. Whoever only works in one, and sends nothing,
 * gets no more than what is theirs to do.
 */
final readonly class WarehouseDashboard implements Dashboard
{
    public function __construct(
        private LowStock $lowStock,
        private BusinessCalendar $calendar,
    ) {}

    public function kind(): DashboardKind
    {
        return DashboardKind::Warehouse;
    }

    public function filters(): array
    {
        return [];
    }

    public function figures(User $viewer, DashboardCriteria $criteria): array
    {
        $mine = [
            'my_open_tasks_count' => Task::query()->open()->where('assignee_id', $viewer->id)->count(),
            'my_assigned_counts_count' => StockCount::query()->where('assigned_to', $viewer->id)->where('status', StockCountStatus::InProgress)->count(),
        ];

        return $viewer->checkPermissionTo('transfers.create') ? [...$this->ofTheWarehouses($viewer), ...$mine] : $mine;
    }

    /**
     * @return array<string, int>
     */
    private function ofTheWarehouses(User $viewer): array
    {
        $alertDays = (int) Setting::valuesOf(SettingGroup::General)['expiry_alert_days'];
        $counts = StockCount::query()
            ->visibleTo($viewer)
            ->toBase()
            ->selectRaw('SUM(status = ?) AS in_progress, SUM(status = ?) AS submitted', [StockCountStatus::InProgress->value, StockCountStatus::Submitted->value])
            ->first();

        return [
            'low_stock_count' => $this->lowStock->count(),
            // A batch may lie in two warehouses.
            'expiring_batches_count' => Balances::expiringBy(CarbonImmutable::parse($this->calendar->today())->addDays($alertDays)->toDateString())
                ->whereIn('s.location_id', Location::query()->where('type', LocationType::Warehouse)->select('id'))
                ->distinct()
                ->count('s.batch_id'),
            'transfers_unconfirmed_count' => Transfer::query()->visibleTo($viewer)->unconfirmed()->count(),
            'agent_returns_in_transit_count' => AgentReturn::query()->visibleTo($viewer)->where('status', AgentReturnStatus::InTransit)->count(),
            'stock_counts_in_progress_count' => (int) ($counts->in_progress ?? 0),
            'stock_counts_submitted_count' => (int) ($counts->submitted ?? 0),
            'sample_requests_new_count' => SampleRequest::query()->visibleTo($viewer)->where('status', SampleRequestStatus::New)->count(),
            'withdraw_requests_open_count' => WithdrawRequest::query()->visibleTo($viewer)->where('status', WithdrawStatus::Requested)->count(),
            'damage_pending_count' => DamageReport::query()->visibleTo($viewer)->where('status', ReturnStatus::Pending)->count(),
        ];
    }
}
