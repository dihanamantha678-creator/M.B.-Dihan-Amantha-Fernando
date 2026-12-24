<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\DisasterType;
use Illuminate\Database\Seeder;

/** Which departments receive which disaster type (FR-31, FR-32). */
class RoutingRuleSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            'flood' => ['DMC', 'LOCALGOV', 'POLICE', 'HEALTH'],
            'landslide' => ['DMC', 'LOCALGOV', 'FIRE', 'HEALTH'],
            'fire' => ['FIRE', 'POLICE', 'HEALTH'],
            'storm' => ['DMC', 'LOCALGOV', 'POLICE'],
            'industrial-accident' => ['FIRE', 'HEALTH', 'POLICE', 'DMC'],
            'road-emergency' => ['POLICE', 'HEALTH'],
        ];

        $departmentIds = Department::pluck('department_id', 'code');

        foreach ($rules as $slug => $codes) {
            $type = DisasterType::where('slug', $slug)->firstOrFail();
            $type->departments()->attach($departmentIds->only($codes)->values());
        }
    }
}
