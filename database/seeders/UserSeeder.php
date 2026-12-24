<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Department;
use App\Models\ResponseTeam;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo accounts for every role, plus sample civilians.
 * Every seeded account uses the password: password  (development only).
 */
class UserSeeder extends Seeder
{
    private const FIRST_NAMES = [
        'Kasun', 'Nuwan', 'Dilini', 'Sanduni', 'Tharindu', 'Chamari', 'Ishara', 'Ruwan', 'Hasini', 'Lahiru',
        'Malsha', 'Pradeep', 'Ayesha', 'Fathima', 'Kavindu', 'Sachini', 'Janith', 'Nadeesha', 'Ravindu', 'Shehan',
    ];

    private const LAST_NAMES = [
        'Perera', 'Fernando', 'Silva', 'Jayasinghe', 'Bandara', 'Wijesinghe', 'Kumara',
        'Dissanayake', 'Herath', 'Gunawardena', 'Ranasinghe', 'Rathnayake', 'Senanayake',
    ];

    /** Districts where most sample civilians live (repeats = more people there). */
    private const CIVILIAN_DISTRICTS = [
        'Colombo', 'Colombo', 'Colombo', 'Colombo', 'Gampaha', 'Gampaha', 'Kalutara', 'Kandy', 'Kandy',
        'Galle', 'Ratnapura', 'Ratnapura', 'Kegalle', 'Kurunegala', 'Matara', 'Badulla', 'Jaffna', 'Trincomalee',
    ];

    public function run(): void
    {
        $password = Hash::make('password');
        $dept = fn (string $code) => Department::where('code', $code)->value('department_id');
        $team = fn (string $name) => ResponseTeam::where('name', $name)->firstOrFail();

        $staff = [
            ['System Administrator', 'admin@dmeas.test', Role::Admin, null, null],
            ['Nimal Jayawardena', 'gov.officer@dmeas.test', Role::GovernmentOfficer, null, null],
            ['Inspector Ruwan Silva', 'police.officer@dmeas.test', Role::DepartmentOfficer, 'POLICE', null],
            ['Officer Chathura Perera', 'fire.officer@dmeas.test', Role::DepartmentOfficer, 'FIRE', null],
            ['Officer Dilhani Fernando', 'dmc.officer@dmeas.test', Role::DepartmentOfficer, 'DMC', null],
            ['Dr. Anoma Wickramasinghe', 'health.officer@dmeas.test', Role::DepartmentOfficer, 'HEALTH', null],
            ['Officer Sunil Bandara', 'localgov.officer@dmeas.test', Role::DepartmentOfficer, 'LOCALGOV', null],
            ['Firefighter Kamal Perera', 'responder.fire@dmeas.test', Role::Responder, 'FIRE', 'Fire Crew Colombo'],
            ['Paramedic Nirosha Silva', 'responder.ambulance@dmeas.test', Role::Responder, 'HEALTH', 'Ambulance Colombo 1'],
            ['Constable Ajith Kumara', 'responder.police@dmeas.test', Role::Responder, 'POLICE', 'Police Unit Colombo Central'],
        ];

        foreach ($staff as [$name, $email, $role, $code, $teamName]) {
            $base = $teamName ? $team($teamName) : null;

            User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'phone' => $this->phone(),
                'role' => $role,
                'department_id' => $code ? $dept($code) : null,
                'response_team_id' => $base?->id,
                'district' => 'Colombo',
                'latitude' => $base?->latitude,
                'longitude' => $base?->longitude,
                'email_verified_at' => now(),
            ]);
        }

        // The main demo civilian lives in Kollupitiya, Colombo 03.
        User::create([
            'name' => 'Sanduni Perera',
            'email' => 'civilian@dmeas.test',
            'password' => $password,
            'phone' => '0771234567',
            'role' => Role::Civilian,
            'district' => 'Colombo',
            'latitude' => 6.9147,
            'longitude' => 79.8520,
            'email_verified_at' => now(),
        ]);

        // 12 neighbours within about 3 km of Kollupitiya, so a demo alert reaches real people.
        for ($i = 1; $i <= 12; $i++) {
            $this->civilian("neighbour{$i}@dmeas.test", 'Colombo', 6.9147, 79.8520, 0.025, $password);
        }

        // 60 civilians spread across the country.
        $centres = config('dmeas.districts');
        for ($i = 1; $i <= 60; $i++) {
            $district = self::CIVILIAN_DISTRICTS[array_rand(self::CIVILIAN_DISTRICTS)];
            [$lat, $lng] = $centres[$district];
            $this->civilian("civilian{$i}@dmeas.test", $district, $lat, $lng, 0.05, $password);
        }
    }

    private function civilian(string $email, string $district, float $lat, float $lng, float $spread, string $password): void
    {
        User::create([
            'name' => self::FIRST_NAMES[array_rand(self::FIRST_NAMES)].' '.self::LAST_NAMES[array_rand(self::LAST_NAMES)],
            'email' => $email,
            'password' => $password,
            'phone' => $this->phone(),
            'role' => Role::Civilian,
            'district' => $district,
            'latitude' => round($lat + $this->jitter($spread), 7),
            'longitude' => round($lng + $this->jitter($spread), 7),
            'email_verified_at' => now(),
        ]);
    }

    /** Random offset of up to +/- $spread degrees (0.01 degrees is about 1.1 km). */
    private function jitter(float $spread): float
    {
        return (mt_rand() / mt_getrandmax() * 2 - 1) * $spread;
    }

    private function phone(): string
    {
        return '07'.random_int(0, 8).str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
    }
}
