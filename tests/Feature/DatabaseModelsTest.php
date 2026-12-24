<?php

namespace Tests\Feature;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\Severity;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\StatusUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseModelsTest extends TestCase
{
    use RefreshDatabase;

    private function makeFloodIncident(User $reporter): Incident
    {
        $flood = DisasterType::create(['name' => 'Flood', 'slug' => 'flood', 'alert_radius_km' => 10]);

        return Incident::create([
            'reported_by' => $reporter->id,
            'disaster_type_id' => $flood->id,
            'severity' => Severity::Serious,
            'description' => 'Water rising near the bridge',
            'latitude' => 6.9147,
            'longitude' => 79.8520,
            'district' => 'Colombo',
        ]);
    }

    public function test_new_users_are_civilians_by_default(): void
    {
        $user = User::factory()->create();

        $this->assertSame(Role::Civilian, $user->fresh()->role);
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_new_incidents_start_as_reported_with_enum_casts(): void
    {
        $incident = $this->makeFloodIncident(User::factory()->create());
        $incident->refresh();

        $this->assertSame(IncidentStatus::Reported, $incident->status);
        $this->assertSame(Severity::Serious, $incident->severity);
        $this->assertSame('Flood', $incident->disasterType->name);
    }

    public function test_routing_rules_link_disaster_types_to_departments(): void
    {
        $fire = DisasterType::create(['name' => 'Fire', 'slug' => 'fire', 'alert_radius_km' => 2]);
        $fireDept = Department::create(['name' => 'Fire and Rescue Services', 'code' => 'FIRE']);
        $police = Department::create(['name' => 'Police Department', 'code' => 'POLICE']);

        $fire->departments()->attach([$fireDept->id, $police->id]);

        $this->assertEqualsCanonicalizing(['FIRE', 'POLICE'], $fire->departments->pluck('code')->all());
        $this->assertSame('Fire', $police->disasterTypes->first()->name);
    }

    public function test_incidents_link_to_departments_and_status_history(): void
    {
        $reporter = User::factory()->create();
        $officer = User::factory()->create(['role' => Role::GovernmentOfficer]);
        $incident = $this->makeFloodIncident($reporter);
        $dmc = Department::create(['name' => 'Disaster Management Centre', 'code' => 'DMC']);

        $incident->departments()->attach($dmc);
        StatusUpdate::create([
            'incident_id' => $incident->id,
            'from_status' => IncidentStatus::Reported,
            'to_status' => IncidentStatus::UnderInvestigation,
            'updated_by' => $officer->id,
        ]);

        $this->assertSame(1, Incident::forDepartment($dmc->id)->count());
        $this->assertSame(IncidentStatus::UnderInvestigation, $incident->statusUpdates->first()->to_status);
        $this->assertSame($reporter->id, $incident->reporter->id);
    }

    public function test_radius_search_finds_only_nearby_users(): void
    {
        // Incident in Kollupitiya, Colombo.
        $near = User::factory()->create(['latitude' => 6.9271, 'longitude' => 79.8612]);   // about 1.7 km away
        $far = User::factory()->create(['latitude' => 7.2906, 'longitude' => 80.6337]);    // Kandy, about 95 km away
        $noLocation = User::factory()->create();

        $ids = User::withinKm(6.9147, 79.8520, 5)->pluck('user_id')->all();

        $this->assertContains($near->id, $ids);
        $this->assertNotContains($far->id, $ids);
        $this->assertNotContains($noLocation->id, $ids);
    }
}
