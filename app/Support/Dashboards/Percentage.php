<?php

namespace App\Support\Dashboards;

final class Percentage
{
    /**
     * Zero when there is nothing to divide by, as for the collection rate.
     */
    public static function of(int $part, int $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 2) : 0.0;
    }
}
