<?php

namespace Tests\Feature\Map;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\TeamStatus;
use App\Events\IncidentReported;
use App\Events\MapChanged;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Dispatch;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** The map, 8.3: response teams for officers (FR-48), and the "map changed" live messages. */
class LiveMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class]);
    }

    private function team(string $name, string $department = 'FIRE', array $attributes = []): ResponseTeam
    {
        return ResponseTeam::create([
            'department_id' => Department::where('code', $department)->value('department_id'),
            'name' => $name,
            'status' => TeamStatus::Available,
            'latitude' => 6.0903,
            'longitude' => 80.1924,
            'location_updated_at' => now()->subMinutes(5),
            ...$attributes,
        ]);
    }

    private function teamIdsFor(User $user): array
    {
        return collect($this->actingAs($user)->getJson('/map/data')->assertOk()->json('teams'))->pluck('id')->all();
    }

    public function test_officers_see_every_team_responders_their_own_and_civilians_none(): void
    {
        $fire = $this->team('Fire Crew Galle');
        $ambulance = $this->team('Ambulance Galle', 'HEALTH');

        foreach ([Role::GovernmentOfficer, Role::DepartmentOfficer, Role::Admin] as $role) {
            // Every department's teams, by name.
            $this->assertSame([$ambulance->id, $fire->id], $this->teamIdsFor(User::factory()->create(['role' => $role])), $role->value);
        }

        $crewMember = User::factory()->create(['role' => Role::Responder, 'response_team_id' => $fire->id]);
        $this->assertSame([$fire->id], $this->teamIdsFor($crewMember));
        $this->assertSame([], $this->teamIdsFor(User::factory()->create(['role' => Role::Responder])));
        $this->assertSame([], $this->teamIdsFor(User::factory()->create()));
    }

    public function test_a_team_shows_its_status_location_and_job(): void
    {
        $officer = User::factory()->create(['role' => Role::GovernmentOfficer]);
        $incident = Incident::factory()->create([
            'disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id'),
            'status' => IncidentStatus::ResponseDispatched,
        ]);
        $busy = $this->team('Fire Crew Galle', 'FIRE', ['status' => TeamStatus::Busy]);
        Dispatch::create(['incident_id' => $incident->id, 'response_team_id' => $busy->id, 'dispatched_by' => $officer->id, 'dispatched_at' => now()]);
        $this->team('Fire Crew Matara', 'FIRE', ['latitude' => null, 'longitude' => null, 'location_updated_at' => null]);

        $this->actingAs($officer)->getJson('/map/data')->assertJsonFragment([
            'id' => $busy->id,
            'name' => 'Fire Crew Galle',
            'department' => 'Fire and Rescue Services',
            'status' => 'busy',
            'status_label' => 'Busy',
            'busy' => true,
            'lat' => 6.0903,
            'lng' => 80.1924,
            'updated' => '5 minutes ago',
            'job' => ['id' => $incident->id, 'type' => 'Fire', 'place' => $incident->placeName(), 'url' => route('incidents.show', $incident)],
        ]);

        $this->actingAs($officer)->get('/map')->assertOk()
            ->assertSee('Response teams (2)')
            ->assertSeeInOrder(['Fire Crew Galle', 'Busy.', 'Location updated 5 minutes ago.', 'Working on: Fire in'])
            ->assertSeeInOrder(['Fire Crew Matara', 'No location saved yet, so it is not on the map.'])
            ->assertSee('data-map-focus="team-'.$busy->id.'"', false);
    }

    public function test_the_page_says_which_live_channels_to_listen_to(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer]))->get('/map')->assertOk()
            ->assertSee('data-live-refresh="map map.teams"', false)
            ->assertSee('data-live-events="map.changed"', false)
            ->assertSee('data-map-teams="1"', false)
            ->assertSee('Team available')
            ->assertSee('Team busy');

        $this->actingAs(User::factory()->create())->get('/map')->assertOk()
            ->assertSee('data-live-refresh="map"', false)
            ->assertSee('data-map-teams="0"', false)
            ->assertDontSee('Team busy')
            ->assertDontSee('Response teams (');
    }

    public function test_the_map_hears_about_reports_stage_changes_and_team_moves(): void
    {
        Event::fake([MapChanged::class]);
        $officer = User::factory()->create(['role' => Role::GovernmentOfficer]);
        $incident = Incident::factory()->create(['status' => IncidentStatus::Reported]);

        IncidentReported::dispatch($incident);
        Event::assertDispatchedTimes(MapChanged::class, 1);
        Event::assertDispatched(MapChanged::class, fn (MapChanged $event) => $event->what === 'incidents');

        $incident->moveTo(IncidentStatus::UnderInvestigation, $officer);
        Event::assertDispatchedTimes(MapChanged::class, 2);

        // FR-48's test: the team moves, and every officer's map is told.
        $this->team('Fire Crew Galle')->updateLocation(6.0500, 80.2100);
        Event::assertDispatched(MapChanged::class, fn (MapChanged $event) => $event->what === 'teams');
    }

    public function test_adding_a_team_puts_it_on_officers_maps(): void
    {
        Event::fake([MapChanged::class]);
        $admin = User::factory()->create(['role' => Role::Admin]);
        $fire = Department::where('code', 'FIRE')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.teams.store', $fire), ['name' => 'Fire Crew Kandy', 'latitude' => 7.29, 'longitude' => 80.63])
            ->assertRedirect();

        Event::assertDispatched(MapChanged::class, fn (MapChanged $event) => $event->what === 'teams');
    }

    public function test_the_message_says_only_what_changed_and_team_moves_have_their_own_channel(): void
    {
        $teams = new MapChanged('teams');
        $incidents = new MapChanged('incidents');

        $this->assertSame('private-map.teams', $teams->broadcastOn()[0]->name);
        $this->assertSame('private-map', $incidents->broadcastOn()[0]->name);
        $this->assertSame('map.changed', $incidents->broadcastAs());
        $this->assertSame(['what' => 'incidents'], $incidents->broadcastWith());
    }
}
