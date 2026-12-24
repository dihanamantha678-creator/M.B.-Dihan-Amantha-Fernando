<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Fill the database with sample data for development and the demo.
     * Run with: php artisan migrate:fresh --seed
     * Order matters: later seeders use rows created by earlier ones.
     */
    public function run(): void
    {
        $this->call([
            DepartmentSeeder::class,
            DisasterTypeSeeder::class,
            RoutingRuleSeeder::class,
            ResponseTeamSeeder::class,
            UserSeeder::class,
            FacilitySeeder::class,
            EvacuationRouteSeeder::class,
            IncidentSeeder::class,
            CommunicationSeeder::class,
        ]);
    }
}
