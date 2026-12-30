<?php

namespace App\Support\Dashboards;

use App\Enums\DashboardKind;
use App\Models\User;

/**
 * The boards there are, in the order of `DashboardKind`.
 */
final readonly class DashboardCatalogue
{
    /** @var list<Dashboard> */
    private array $dashboards;

    public function __construct(
        WarehouseDashboard $warehouse,
        SupervisorDashboard $supervisor,
        SalesManagerDashboard $salesManager,
        ScientificDashboard $scientific,
        AccountingDashboard $accounting,
        AgentDashboard $agent,
    ) {
        $this->dashboards = [$warehouse, $supervisor, $salesManager, $scientific, $accounting, $agent];
    }

    public function find(DashboardKind $kind): ?Dashboard
    {
        return array_find($this->dashboards, fn (Dashboard $dashboard): bool => $dashboard->kind() === $kind);
    }

    public function firstOpenTo(User $viewer): ?Dashboard
    {
        return array_find($this->dashboards, fn (Dashboard $dashboard): bool => $viewer->checkPermissionTo($dashboard->kind()->permission()));
    }
}
