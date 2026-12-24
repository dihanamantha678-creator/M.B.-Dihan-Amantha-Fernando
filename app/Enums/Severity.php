<?php

namespace App\Enums;

enum Severity: int
{
    case Minor = 1;
    case Moderate = 2;
    case Serious = 3;
    case Severe = 4;
    case Critical = 5;

    public function label(): string
    {
        return match ($this) {
            self::Minor => 'Minor',
            self::Moderate => 'Moderate',
            self::Serious => 'Serious',
            self::Severe => 'Severe',
            self::Critical => 'Critical',
        };
    }

    /** Marker colour on the map (FR-45). */
    public function colour(): string
    {
        return match ($this) {
            self::Minor => '#2e7d32',
            self::Moderate => '#9e9d24',
            self::Serious => '#ef6c00',
            self::Severe => '#d84315',
            self::Critical => '#b71c1c',
        };
    }
}
