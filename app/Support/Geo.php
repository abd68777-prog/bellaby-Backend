<?php

namespace App\Support;

/**
 * Distances between places on the earth.
 */
final class Geo
{
    private const int EARTH_RADIUS_METERS = 6_371_000;

    /**
     * One degree of latitude, to cut a query down to a box before measuring.
     */
    public const int METERS_PER_DEGREE = 111_000;

    /**
     * The great-circle distance.
     */
    public static function distanceMeters(float $lat, float $lng, float $otherLat, float $otherLng): float
    {
        $latitude = deg2rad($otherLat - $lat) / 2;
        $longitude = deg2rad($otherLng - $lng) / 2;
        $half = sin($latitude) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($otherLat)) * sin($longitude) ** 2;

        return 2 * self::EARTH_RADIUS_METERS * asin(min(1.0, sqrt($half)));
    }
}
