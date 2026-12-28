<?php

namespace App\Features\ProviderMatching;

class StraightLineDistance
{
    public static function kilometers(float $latitude, float $longitude, float $otherLatitude, float $otherLongitude): float
    {
        $deltaLatitude = deg2rad($otherLatitude - $latitude);
        $deltaLongitude = deg2rad($otherLongitude - $longitude);
        $a = sin($deltaLatitude / 2) ** 2
            + cos(deg2rad($latitude)) * cos(deg2rad($otherLatitude)) * sin($deltaLongitude / 2) ** 2;

        return 6371.0088 * 2 * asin(sqrt(max(0, min(1, $a))));
    }
}
