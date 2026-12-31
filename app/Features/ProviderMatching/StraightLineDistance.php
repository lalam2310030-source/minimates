<?php

namespace App\Features\ProviderMatching;

class StraightLineDistance
{
    public const EARTH_RADIUS_KM = 6371.0088;

    /** Fixed columns only; all origin values are bound parameters. */
    public static function sqlExpression(float $latitude, float $longitude): array
    {
        $a = 'POWER(SIN(RADIANS(service_latitude - ?) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS(service_latitude)) * POWER(SIN(RADIANS(service_longitude - ?) / 2), 2)';

        return [self::EARTH_RADIUS_KM.' * 2 * ASIN(SQRT(LEAST(1, GREATEST(0, '.$a.'))))', [$latitude, $latitude, $longitude]];
    }

    public static function kilometers(float $latitude, float $longitude, float $otherLatitude, float $otherLongitude): float
    {
        $deltaLatitude = deg2rad($otherLatitude - $latitude);
        $deltaLongitude = deg2rad($otherLongitude - $longitude);
        $a = sin($deltaLatitude / 2) ** 2
            + cos(deg2rad($latitude)) * cos(deg2rad($otherLatitude)) * sin($deltaLongitude / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * asin(sqrt(max(0, min(1, $a))));
    }
}
