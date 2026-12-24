<?php

namespace App\Support;

/** The 25 districts of Sri Lanka and their centre points (from config/dmeas.php). */
class Districts
{
    /** @return array<int, string> */
    public static function names(): array
    {
        return array_keys(config('dmeas.districts'));
    }

    /** @return array{0: float, 1: float} [latitude, longitude] */
    public static function centre(string $district): array
    {
        return config('dmeas.districts')[$district];
    }
}
