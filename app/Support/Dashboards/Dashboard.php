<?php

namespace App\Support\Dashboards;

use App\Enums\DashboardKind;
use App\Models\User;

/**
 * The board of one role, with figures that are ready to show.
 */
interface Dashboard
{
    public function kind(): DashboardKind;

    /**
     * What it can be limited by, of `month`, `agent_id`, `rep_id` and
     * `governorate_id`.
     *
     * @return list<string>
     */
    public function filters(): array;

    /**
     * @return array<string, mixed> The fields after `kind`.
     */
    public function figures(User $viewer, DashboardCriteria $criteria): array;
}
