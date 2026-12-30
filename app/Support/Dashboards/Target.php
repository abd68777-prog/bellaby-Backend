<?php

namespace App\Support\Dashboards;

/**
 * A figure against its target in the month's plan. No plan exists before BE-45,
 * so there is no target yet.
 */
final class Target
{
    /**
     * @return array{target: null, actual: int|float|null, achievement_pct: null}
     */
    public static function none(int|float|null $actual = null): array
    {
        return ['target' => null, 'actual' => $actual, 'achievement_pct' => null];
    }
}
