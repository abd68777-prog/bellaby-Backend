<?php

namespace App\Support\Scoring\Kpis;

use App\Models\User;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Collection;

/**
 * The indicators that only one role has. One left out, or null, had nothing to
 * be measured by in the month.
 *
 * @phpstan-type Measures array<string, ?Measure>
 */
interface RoleKpis
{
    /**
     * @param  Collection<int, User>  $users  Those of the role.
     * @param  array<int, float>  $repTotals  What the representatives scored, by their id.
     * @return array<int, Measures> By the user's id, then the indicator's key.
     */
    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array;
}
