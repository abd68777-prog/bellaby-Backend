<?php

namespace App\Support\Scoring;

/**
 * An indicator as measured: its raw value in its own unit, and the points from
 * 0 to 100 it earns. Where there is nothing to measure there is no measure, not
 * a zero.
 */
final readonly class Measure
{
    public float $points;

    public function __construct(public float $raw, float $points)
    {
        $this->points = max(0.0, min(100.0, $points));
    }

    /**
     * A percentage that is its own points.
     */
    public static function percent(float $percent): self
    {
        return new self($percent, $percent);
    }

    /**
     * Null when there is nothing to divide by.
     */
    public static function share(float $part, float $whole): ?self
    {
        return $whole > 0 ? self::percent($part / $whole * 100) : null;
    }

    /**
     * What is left of a hundred without a share, such as the rejected visits.
     */
    public static function without(float $part, float $whole): ?self
    {
        return $whole > 0 ? self::percent(max(0.0, 100 - $part / $whole * 100)) : null;
    }

    /**
     * Null when there are no values.
     *
     * @param  list<float>  $values
     */
    public static function average(array $values): ?self
    {
        return $values === [] ? null : self::percent(array_sum($values) / count($values));
    }
}
