<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

/** The 5 authorities named in the brief (FR-32). */
class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            ['name' => 'Police Department', 'code' => 'POLICE'],
            ['name' => 'Fire and Rescue Services', 'code' => 'FIRE'],
            ['name' => 'Disaster Management Centre', 'code' => 'DMC'],
            ['name' => 'Hospitals and Ambulance Services', 'code' => 'HEALTH'],
            ['name' => 'Local Government Authorities', 'code' => 'LOCALGOV'],
        ];

        foreach ($departments as $department) {
            Department::create($department);
        }
    }
}
