<?php

namespace Database\Seeders;

use App\Enums\FacilityType;
use App\Models\Department;
use App\Models\Facility;
use Illuminate\Database\Seeder;

/**
 * Sample hospitals and shelters for the map (FR-47).
 * Coordinates are approximate and for demonstration only.
 * Hospitals are run by Hospitals and Ambulance Services, shelters by the Disaster Management Centre.
 */
class FacilitySeeder extends Seeder
{
    public function run(): void
    {
        $health = Department::where('code', 'HEALTH')->value('department_id');
        $dmc = Department::where('code', 'DMC')->value('department_id');

        $hospitals = [
            ['National Hospital of Sri Lanka', 'Colombo', 'Colombo 10', 6.9190, 79.8670],
            ['Lady Ridgeway Hospital for Children', 'Colombo', 'Colombo 08', 6.9195, 79.8753],
            ['Colombo South Teaching Hospital', 'Colombo', 'Kalubowila', 6.8670, 79.8740],
            ['Colombo North Teaching Hospital', 'Gampaha', 'Ragama', 7.0290, 79.9210],
            ['National Hospital Kandy', 'Kandy', 'Kandy', 7.2870, 80.6330],
            ['Teaching Hospital Karapitiya', 'Galle', 'Karapitiya', 6.0660, 80.2240],
            ['Teaching Hospital Ratnapura', 'Ratnapura', 'Ratnapura', 6.6930, 80.3990],
        ];

        foreach ($hospitals as [$name, $district, $address, $lat, $lng]) {
            Facility::create([
                'type' => FacilityType::Hospital, 'department_id' => $health, 'name' => $name, 'district' => $district,
                'address' => $address, 'latitude' => $lat, 'longitude' => $lng,
            ]);
        }

        $shelters = [
            ['Kollupitiya Community Hall Shelter', 'Colombo', 'Kollupitiya', 6.9110, 79.8510, 250],
            ['Wellawatte School Shelter', 'Colombo', 'Wellawatte', 6.8760, 79.8610, 400],
            ['Kolonnawa Temple Shelter', 'Colombo', 'Kolonnawa', 6.9300, 79.8950, 300],
            ['Kelaniya Community Centre Shelter', 'Gampaha', 'Kelaniya', 6.9600, 79.9180, 350],
            ['Kandy Town Hall Shelter', 'Kandy', 'Kandy', 7.2930, 80.6370, 500],
            ['Galle Municipal Hall Shelter', 'Galle', 'Galle', 6.0350, 80.2170, 300],
            ['Ratnapura Community Centre Shelter', 'Ratnapura', 'Ratnapura', 6.6850, 80.4030, 450],
        ];

        foreach ($shelters as [$name, $district, $address, $lat, $lng, $capacity]) {
            Facility::create([
                'type' => FacilityType::Shelter, 'department_id' => $dmc, 'name' => $name, 'district' => $district,
                'address' => $address, 'latitude' => $lat, 'longitude' => $lng, 'capacity' => $capacity,
            ]);
        }
    }
}
