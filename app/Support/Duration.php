<?php

namespace App\Support;

/** Lengths of time in words for the pages: "under 1 min", "45 min", "2 h 5 min", "3 d 4 h". */
class Duration
{
    public static function text(float $minutes): string
    {
        $minutes = (int) round($minutes);

        if ($minutes < 1) {
            return 'under 1 min';
        }
        if ($minutes < 60) {
            return "{$minutes} min";
        }
        if ($minutes < 24 * 60) {
            $hours = intdiv($minutes, 60);
            $rest = $minutes % 60;

            return $rest === 0 ? "{$hours} h" : "{$hours} h {$rest} min";
        }

        $days = intdiv($minutes, 24 * 60);
        $hours = intdiv($minutes % (24 * 60), 60);

        return $hours === 0 ? "{$days} d" : "{$days} d {$hours} h";
    }

    /** A total of many people's time, in hours: "10,363 h" reads better than "431 d 19 h". */
    public static function hours(float $minutes): string
    {
        return $minutes < 60 ? self::text($minutes) : number_format(round($minutes / 60)).' h';
    }
}
