<?php

namespace App\Support;

/** Distances in words for the pages: "under 100 m", "450 m", "3.2 km". */
class Distance
{
    /**
     * Straight-line distance in km between two points (the haversine formula).
     * The database does the same with ST_Distance_Sphere; this one is for a single
     * pair of points in PHP, such as an alert's distance from one person's home.
     */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Shortest distance in km from a point to a line of [latitude, longitude] points, such as
     * an evacuation route. It measures to the nearest part of the line, not only its corners:
     * a point beside the middle of a long straight road is close to that road.
     *
     * Across a few km the earth is flat enough to treat the points as x/y in km around the
     * point, which keeps the maths simple. An empty line is infinitely far away.
     *
     * @param  array<int, array{0: float, 1: float}>  $path
     */
    public static function toPathKm(float $lat, float $lng, array $path): float
    {
        $kmPerLat = 110.574;
        $kmPerLng = 111.320 * cos(deg2rad($lat));
        // Every corner as x/y in km, with our point at (0, 0).
        $points = array_map(fn (array $p) => [((float) $p[1] - $lng) * $kmPerLng, ((float) $p[0] - $lat) * $kmPerLat], array_values($path));

        if ($points === []) {
            return INF;
        }
        if (count($points) === 1) {
            return hypot($points[0][0], $points[0][1]);
        }

        $best = INF;
        for ($i = 0; $i < count($points) - 1; $i++) {
            [$ax, $ay] = $points[$i];
            [$bx, $by] = $points[$i + 1];
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $lengthSquared = $dx * $dx + $dy * $dy;
            // How far along this piece of line the closest spot is: 0 = its start, 1 = its end.
            $t = $lengthSquared > 0 ? max(0, min(1, -($ax * $dx + $ay * $dy) / $lengthSquared)) : 0;
            $best = min($best, hypot($ax + $t * $dx, $ay + $t * $dy));
        }

        return $best;
    }

    /**
     * Length in km of a line of [latitude, longitude] points, corner to corner.
     *
     * @param  array<int, array{0: float, 1: float}>  $path
     */
    public static function pathKm(array $path): float
    {
        $path = array_values($path);
        $km = 0.0;
        for ($i = 0; $i < count($path) - 1; $i++) {
            $km += self::km((float) $path[$i][0], (float) $path[$i][1], (float) $path[$i + 1][0], (float) $path[$i + 1][1]);
        }

        return $km;
    }

    public static function text(float $km): string
    {
        return match (true) {
            $km < 0.1 => 'under 100 m',
            $km < 1 => (round($km * 10) * 100).' m', // to the nearest 100 m: 0.43 km -> "400 m"
            default => number_format($km, 1).' km',
        };
    }
}
