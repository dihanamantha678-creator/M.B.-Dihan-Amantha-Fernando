<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** "Good morning", "Good afternoon" or "Good evening" for the dashboards (Part 11), in Sri Lankan time. */
final class Greeting
{
    public static function text(?Carbon $at = null): string
    {
        $hour = ($at ?? now())->hour;

        return match (true) {
            $hour < 12 => 'Good morning',
            $hour < 17 => 'Good afternoon',
            default => 'Good evening',
        };
    }
}
