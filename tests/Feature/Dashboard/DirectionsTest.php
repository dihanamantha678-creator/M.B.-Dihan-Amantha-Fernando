<?php

namespace Tests\Feature\Dashboard;

use App\Enums\FacilityType;
use App\Enums\Role;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Facility;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use App\Support\Directions;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\ResponseTeamSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directions links start from a place DMEAS knows, so Google Maps never has to guess where the
 * person is. Found on 21 Dec: without a start, Google guessed another country and showed an empty map.
 */
class DirectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_directions_link_starts_from_the_given_point(): void
    {
        $this->assertSame(
            'https://www.google.com/maps/dir/?api=1&origin=6.9147%2C79.852&destination=6.0286%2C80.2168&travelmode=driving',
            Directions::url(6.0286, 80.2168, 6.9147, 79.8520, 'driving'),
        );
        // No known start: Google Maps asks the browser, as before.
        $this->assertSame(
            'https://www.google.com/maps/dir/?api=1&destination=6.0286%2C80.2168',
            Directions::url(6.0286, 80.2168),
        );
    }

    public function test_a_responders_directions_start_from_the_teams_last_location(): void
    {
        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class, ResponseTeamSeeder::class]);
        $team = ResponseTeam::where('name', 'Fire Crew Colombo')->firstOrFail();
        $team->update(['latitude' => 6.9271, 'longitude' => 79.8612]);
        $responder = User::factory()->create(['role' => Role::Responder, 'response_team_id' => $team->id]);
        $officer = User::factory()->create(['role' => Role::DepartmentOfficer, 'department_id' => Department::where('code', 'FIRE')->value('department_id')]);

        $fire = Incident::factory()->verified()->at(6.9147, 79.8520)->create(['disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id')]);
        $fire->routeToDepartments();
        $this->actingAs($officer)->post("/reports/{$fire->id}/dispatches", ['teams' => [$team->id]])->assertSessionHasNoErrors();

        $this->actingAs($responder)->get('/dashboard')->assertOk()
            ->assertSee(Directions::url(6.9147, 79.8520, 6.9271, 79.8612, 'driving'));
    }

    public function test_a_civilians_directions_to_the_nearest_shelter_start_from_their_home(): void
    {
        Facility::create([
            'type' => FacilityType::Shelter, 'name' => 'Kollupitiya Temple Hall', 'district' => 'Colombo',
            'latitude' => 6.9120, 'longitude' => 79.8500,
        ]);
        $person = User::factory()->create(['latitude' => 6.9147, 'longitude' => 79.8520]);

        $this->actingAs($person)->get('/dashboard')->assertOk()
            ->assertSee('Kollupitiya Temple Hall')
            ->assertSee(Directions::url(6.9120, 79.8500, 6.9147, 79.8520));
    }
}
