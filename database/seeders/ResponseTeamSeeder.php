<?php

namespace Database\Seeders;

use App\Enums\TeamStatus;
use App\Models\Department;
use App\Models\ResponseTeam;
use Illuminate\Database\Seeder;

/** Response teams with their base locations (FR-33, FR-37). */
class ResponseTeamSeeder extends Seeder
{
    public function run(): void
    {
        $teams = [
            'POLICE' => [
                ['Police Unit Colombo Central', 6.9344, 79.8428],
                ['Police Unit Bambalapitiya', 6.8900, 79.8560],
                ['Police Unit Kandy', 7.2950, 80.6350],
                ['Police Unit Galle', 6.0330, 80.2150],
            ],
            'FIRE' => [
                ['Fire Crew Colombo', 6.9220, 79.8600],
                ['Fire Crew Dehiwala', 6.8510, 79.8650],
                ['Fire Crew Kandy', 7.2920, 80.6320],
            ],
            'DMC' => [
                ['DMC Rapid Response Colombo', 6.9010, 79.8700],
                ['DMC Rapid Response Ratnapura', 6.6828, 80.3992],
                ['DMC Rapid Response Kandy', 7.2906, 80.6337],
            ],
            'HEALTH' => [
                ['Ambulance Colombo 1', 6.9190, 79.8670],
                ['Ambulance Colombo 2', 6.8670, 79.8740],
                ['Ambulance Kandy', 7.2870, 80.6330],
                ['Ambulance Galle', 6.0660, 80.2240],
            ],
            'LOCALGOV' => [
                ['Colombo MC Disaster Unit', 6.9170, 79.8640],
                ['Kandy MC Works Team', 7.2930, 80.6340],
                ['Gampaha District Disaster Team', 7.0873, 80.0144],
            ],
        ];

        foreach ($teams as $code => $list) {
            $department = Department::where('code', $code)->firstOrFail();

            foreach ($list as [$name, $lat, $lng]) {
                ResponseTeam::create([
                    'department_id' => $department->id,
                    'name' => $name,
                    'status' => TeamStatus::Available,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'location_updated_at' => now(),
                ]);
            }
        }
    }
}
