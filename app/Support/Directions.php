<?php

namespace App\Support;

/**
 * Google Maps directions links.
 *
 * Always give a starting point when DMEAS knows one. Without it, Google Maps starts from
 * "your location", and when the browser can't tell it (location turned off, or a guess from
 * the internet connection) it may start from another country and draw an empty map.
 */
final class Directions
{
    public static function url(float $toLat, float $toLng, ?float $fromLat = null, ?float $fromLng = null, ?string $travelMode = null): string
    {
        $query = ['api' => 1];

        if ($fromLat !== null && $fromLng !== null) {
            $query['origin'] = self::point($fromLat, $fromLng);
        }
        $query['destination'] = self::point($toLat, $toLng);
        if ($travelMode !== null) {
            $query['travelmode'] = $travelMode; // driving, walking, bicycling or transit
        }

        return 'https://www.google.com/maps/dir/?'.http_build_query($query);
    }

    /** "6.9147,79.852": 7 decimal places is about 1 cm, more than any GPS gives. */
    private static function point(float $lat, float $lng): string
    {
        return round($lat, 7).','.round($lng, 7);
    }
}
