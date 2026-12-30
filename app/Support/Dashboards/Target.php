<?php

namespace App\Support\Dashboards;

/**
 * A figure against its target in the month's plan.
 */
final class Target
{
    /**
     * @param  ?float  $target  Null when no plan sets one.
     * @return array{target: ?float, actual: int|float|null, achievement_pct: ?float}
     */
    public static function of(?float $target, int|float|null $actual): array
    {
        return [
            'target' => $target,
            'actual' => $actual,
            'achievement_pct' => $target > 0 && $actual !== null ? round($actual / $target * 100, 2) : null,
        ];
    }
}
