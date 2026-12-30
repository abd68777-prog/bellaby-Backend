<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Kpi;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Collection;

/**
 * The three of the month's plan come with the plans (BE-45).
 */
final readonly class ScientificManagerKpis implements RoleKpis
{
    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        return array_fill_keys($users->modelKeys(), [Kpi::AllRepsPerformance->value => Measure::average(array_values($repTotals))]);
    }
}
