<?php

namespace App\Enums;

/** Where a report's position came from (FR-11). */
enum LocationSource: string
{
    case Gps = 'gps';                 // "Use my current location"
    case Home = 'home';               // "Use my home location"
    case Typed = 'typed';             // numbers typed into the boxes
    case DistrictCentre = 'district'; // nothing shared, so the district centre was used

    public function label(): string
    {
        return match ($this) {
            self::Gps => 'Device location',
            self::Home => "Reporter's saved home location",
            self::Typed => 'Typed in by the reporter',
            self::DistrictCentre => 'District centre only',
        };
    }
}
