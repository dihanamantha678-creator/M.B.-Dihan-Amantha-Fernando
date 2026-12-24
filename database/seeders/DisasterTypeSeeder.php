<?php

namespace Database\Seeders;

use App\Models\DisasterType;
use Illuminate\Database\Seeder;

/** Disaster types from the brief, each with its own alert radius (FR-21) and safety instructions (FR-23). */
class DisasterTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            [
                'name' => 'Flood', 'slug' => 'flood', 'alert_radius_km' => 10,
                'safety_instructions' => 'Move to higher ground now. Do not walk or drive through flood water. Switch off electricity at the main switch.',
            ],
            [
                'name' => 'Landslide', 'slug' => 'landslide', 'alert_radius_km' => 3,
                'safety_instructions' => 'Leave slopes and the area below them now. Watch for cracks, tilting trees and muddy water. Do not return until officers say it is safe.',
            ],
            [
                'name' => 'Fire', 'slug' => 'fire', 'alert_radius_km' => 2,
                'safety_instructions' => 'Avoid the area and keep roads clear for fire crews. Close windows if smoke reaches you. Call 110 if the fire spreads.',
            ],
            [
                'name' => 'Storm', 'slug' => 'storm', 'alert_radius_km' => 15,
                'safety_instructions' => 'Stay indoors and away from windows. Keep clear of fallen trees and power lines.',
            ],
            [
                'name' => 'Industrial accident', 'slug' => 'industrial-accident', 'alert_radius_km' => 5,
                'safety_instructions' => 'Stay indoors and close all doors and windows. Avoid the area and follow instructions from officers.',
            ],
            [
                'name' => 'Road emergency', 'slug' => 'road-emergency', 'alert_radius_km' => 1,
                'safety_instructions' => 'Avoid the road and use another route. Keep the road clear for emergency vehicles.',
            ],
        ];

        foreach ($types as $type) {
            DisasterType::create($type);
        }
    }
}
