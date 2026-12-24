<?php

namespace Tests\Feature\Dispatch;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\TeamStatus;
use App\Events\TeamsChanged;
use App\Exceptions\DispatchRefused;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\ResponseTeamSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Sending response teams (FR-35), busy teams (FR-36), team locations (FR-37)
 * and the responder's view of their team's jobs (FR-38).
 */
class DispatchTest extends TestCase
{
    use RefreshDatabase;

    private User $fireOfficer;

    protected function setUp(): void
    {
        parent::setUp();

        // The real departments, routing rules and response teams with their base locations.
        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class, ResponseTeamSeeder::class]);
        $this->fireOfficer = $this->officerOf('FIRE');
    }

    private function officerOf(string $code): User
    {
        return User::factory()->create([
            'role' => Role::DepartmentOfficer,
            'department_id' => Department::where('code', $code)->value('department_id'),
        ]);
    }

    private function team(string $name): ResponseTeam
    {
        return ResponseTeam::where('name', $name)->firstOrFail();
    }

    private function responderOf(ResponseTeam $team): User
    {
        return User::factory()->create(['role' => Role::Responder, 'response_team_id' => $team->id]);
    }

    /** A verified fire in Colombo, sent to Fire, Health and Police like the real routing rules do. */
    private function fire(): Incident
    {
        $incident = Incident::factory()->verified()->at(6.9147, 79.8520)->create([
            'disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id'),
        ]);
        $incident->routeToDepartments();

        return $incident;
    }

    private function send(Incident $incident, ResponseTeam ...$teams)
    {
        return $this->actingAs($this->fireOfficer)->post("/reports/{$incident->id}/dispatches", [
            'teams' => array_map(fn (ResponseTeam $team) => $team->id, $teams),
        ]);
    }

    public function test_an_officer_can_send_several_teams_at_once(): void
    {
        $incident = $this->fire();
        $colombo = $this->team('Fire Crew Colombo');
        $dehiwala = $this->team('Fire Crew Dehiwala');

        $this->send($incident, $colombo, $dehiwala)
            ->assertRedirect("/reports/{$incident->id}")
            ->assertSessionHas('status', 'Sent Fire Crew Colombo and Fire Crew Dehiwala. They are busy until released.');

        $this->assertSame(2, $incident->dispatches()->ongoing()->count());
        $this->assertSame(TeamStatus::Busy, $colombo->fresh()->status);
        $this->assertSame(TeamStatus::Busy, $dehiwala->fresh()->status);

        // The first teams move the incident on, with who did it and a note (FR-43).
        $this->assertSame(IncidentStatus::ResponseDispatched, $incident->fresh()->status);
        $this->assertDatabaseHas('status_updates', [
            'incident_id' => $incident->id,
            'to_status' => IncidentStatus::ResponseDispatched->value,
            'updated_by' => $this->fireOfficer->id,
            'note' => 'Sent Fire Crew Colombo and Fire Crew Dehiwala.',
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'incident.dispatched', 'subject_id' => $incident->id]);
    }

    public function test_a_busy_team_cannot_be_sent_anywhere_else(): void
    {
        $first = $this->fire();
        $second = $this->fire();
        $colombo = $this->team('Fire Crew Colombo');
        $dehiwala = $this->team('Fire Crew Dehiwala');
        $this->send($first, $colombo);

        // The page was opened before Colombo was sent, so the officer still ticks it.
        $this->send($second, $colombo, $dehiwala)
            ->assertRedirect("/reports/{$second->id}")
            ->assertSessionHasErrors(['teams' => "Fire Crew Colombo is no longer available. It is at incident #{$first->id}. Nothing was sent. Choose again."]);

        // All or nothing: Dehiwala was not sent either, and the second incident did not move.
        $this->assertSame(0, $second->dispatches()->count());
        $this->assertSame(TeamStatus::Available, $dehiwala->fresh()->status);
        $this->assertSame(IncidentStatus::UnderInvestigation, $second->fresh()->status);
    }

    public function test_sending_more_teams_later_does_not_change_the_stage_again(): void
    {
        $incident = $this->fire();
        $this->send($incident, $this->team('Fire Crew Colombo'));
        $this->send($incident, $this->team('Fire Crew Dehiwala'))->assertSessionHasNoErrors();

        $this->assertSame(2, $incident->dispatches()->count());
        $this->assertSame(1, $incident->statusUpdates()->where('to_status', IncidentStatus::ResponseDispatched)->count());
    }

    public function test_officers_can_only_send_their_own_departments_teams(): void
    {
        $incident = $this->fire();

        $this->send($incident, $this->team('Police Unit Colombo Central'))
            ->assertSessionHasErrors(['teams.0' => 'Choose teams from your own department.']);
        $this->send($incident)->assertSessionHasErrors(['teams' => 'Tick at least one team to send.']);

        $this->assertSame(0, $incident->dispatches()->count());
    }

    public function test_only_officers_of_a_department_the_incident_was_sent_to_can_send_teams(): void
    {
        $incident = $this->fire(); // sent to Fire, Health and Police, not DMC
        $dmcTeam = $this->team('DMC Rapid Response Colombo');

        $this->actingAs($this->officerOf('DMC'))
            ->post("/reports/{$incident->id}/dispatches", ['teams' => [$dmcTeam->id]])->assertForbidden();

        foreach ([Role::GovernmentOfficer, Role::Admin, Role::Responder, Role::Civilian] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->post("/reports/{$incident->id}/dispatches", ['teams' => [$dmcTeam->id]])->assertForbidden();
        }

        $this->assertSame(0, $incident->dispatches()->count());
    }

    public function test_teams_cannot_be_sent_before_verification_or_after_closing(): void
    {
        $colombo = $this->team('Fire Crew Colombo');

        $closed = $this->fire();
        $closed->update(['status' => IncidentStatus::Closed]);
        $this->send($closed, $colombo)->assertForbidden();

        // Closed between opening the page and pressing Send: the locked check inside refuses it.
        $racing = $this->fire();
        $racing->update(['status' => IncidentStatus::Closed]);
        try {
            $racing->dispatchTeams([$colombo->id], $this->fireOfficer);
            $this->fail('A closed incident accepted a team.');
        } catch (DispatchRefused $e) {
            $this->assertSame("Incident #{$racing->id} is Disaster Resolved / Closed, so teams can't be sent to it now.", $e->getMessage());
        }
        $this->assertSame(TeamStatus::Available, $colombo->fresh()->status);
    }

    public function test_releasing_a_team_makes_it_available_again(): void
    {
        $incident = $this->fire();
        $colombo = $this->team('Fire Crew Colombo');
        $this->send($incident, $colombo);
        $dispatch = $incident->dispatches()->first();

        $this->actingAs($this->fireOfficer)->post("/dispatches/{$dispatch->id}/release")
            ->assertSessionHas('status', 'Fire Crew Colombo is released and available again.');

        $this->assertNotNull($dispatch->fresh()->completed_at);
        $this->assertSame(TeamStatus::Available, $colombo->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'dispatch.released', 'subject_id' => $incident->id]);

        // A second click (or a second officer) gets a message, not an error.
        $this->actingAs($this->fireOfficer)->post("/dispatches/{$dispatch->id}/release")
            ->assertSessionHas('status', 'Fire Crew Colombo was already released.');
    }

    public function test_only_the_teams_own_department_can_release_it(): void
    {
        $incident = $this->fire();
        $this->send($incident, $this->team('Fire Crew Colombo'));
        $dispatch = $incident->dispatches()->first();

        $this->actingAs($this->officerOf('POLICE'))->post("/dispatches/{$dispatch->id}/release")->assertForbidden();
        $this->actingAs($this->responderOf($this->team('Fire Crew Colombo')))->post("/dispatches/{$dispatch->id}/release")->assertForbidden();

        $this->assertTrue($dispatch->fresh()->isOngoing());
    }

    public function test_closing_an_incident_releases_its_teams(): void
    {
        $incident = $this->fire();
        $colombo = $this->team('Fire Crew Colombo');
        $this->send($incident, $colombo);

        $this->actingAs($this->fireOfficer);
        $incident->fresh()->moveTo(IncidentStatus::UnderControl, $this->fireOfficer);
        $incident->fresh()->moveTo(IncidentStatus::Closed, $this->fireOfficer);

        $this->assertSame(0, $incident->dispatches()->ongoing()->count());
        $this->assertSame(TeamStatus::Available, $colombo->fresh()->status);
    }

    public function test_the_send_panel_lists_available_teams_nearest_first_and_busy_ones_last(): void
    {
        $incident = $this->fire(); // Colombo Fort
        $kandy = $this->team('Fire Crew Kandy');
        $elsewhere = $this->fire();
        $this->send($elsewhere, $kandy);

        $response = $this->actingAs($this->fireOfficer)->get("/reports/{$incident->id}")->assertOk()
            ->assertSee('Send a team')
            ->assertSeeInOrder(['Fire Crew Colombo', 'Fire Crew Dehiwala', 'Fire Crew Kandy'])
            ->assertSee("Busy at incident #{$elsewhere->id}");

        // The busy team is shown but can't be ticked (FR-36).
        $this->assertMatchesRegularExpression('/value="'.$kandy->id.'" id="team-'.$kandy->id.'"\s+disabled/', $response->getContent());

        // Not for an officer whose department the incident was not sent to.
        $this->actingAs($this->officerOf('DMC'))->get("/reports/{$incident->id}")->assertOk()->assertDontSee('Send a team');
    }

    public function test_responders_can_open_only_incidents_their_team_was_sent_to(): void
    {
        $incident = $this->fire();
        $colombo = $this->team('Fire Crew Colombo');
        $responder = $this->responderOf($colombo);
        $otherResponder = $this->responderOf($this->team('Fire Crew Dehiwala'));

        $this->actingAs($responder)->get("/reports/{$incident->id}")->assertForbidden();

        $this->send($incident, $colombo);
        $this->actingAs($responder)->get("/reports/{$incident->id}")->assertOk()->assertSee('Fire Crew Colombo');
        $this->actingAs($otherResponder)->get("/reports/{$incident->id}")->assertForbidden();

        // Still allowed after the job ends, for the "Earlier jobs" list.
        $incident->dispatches()->first()->release();
        $this->actingAs($responder)->get("/reports/{$incident->id}")->assertOk();
    }

    public function test_the_responder_dashboard_shows_the_teams_jobs(): void
    {
        $incident = $this->fire();
        $colombo = $this->team('Fire Crew Colombo');
        $responder = $this->responderOf($colombo);
        $otherResponder = $this->responderOf($this->team('Fire Crew Dehiwala'));

        $this->actingAs($responder)->get('/dashboard')->assertOk()->assertSee('No jobs right now.');

        $this->send($incident, $colombo);
        $this->actingAs($responder)->get('/dashboard')
            ->assertSee("Open incident #{$incident->id}")
            ->assertSee('Busy until an officer releases the team.')
            ->assertSee("teams.{$colombo->id} incidents.{$incident->id}", false); // live channels
        $this->actingAs($otherResponder)->get('/dashboard')->assertDontSee("Open incident #{$incident->id}");

        $incident->dispatches()->first()->release();
        $this->actingAs($responder)->get('/dashboard')
            ->assertSee('No jobs right now.')
            ->assertSee("#{$incident->id} Fire"); // in Earlier jobs
    }

    public function test_a_teams_location_can_be_saved_by_its_responders_and_its_department(): void
    {
        $colombo = $this->team('Fire Crew Colombo');

        $this->actingAs($this->responderOf($colombo))
            ->patch("/teams/{$colombo->id}/location", ['latitude' => 6.9271, 'longitude' => 79.8612])
            ->assertSessionHas('status', 'Location saved for Fire Crew Colombo.');
        $colombo->refresh();
        $this->assertSame('6.9271000', $colombo->latitude);
        $this->assertNotNull($colombo->location_updated_at);

        $this->actingAs($this->fireOfficer)
            ->patch("/teams/{$colombo->id}/location", ['latitude' => 6.93, 'longitude' => 79.85])->assertSessionHasNoErrors();

        $this->actingAs($this->officerOf('POLICE'))
            ->patch("/teams/{$colombo->id}/location", ['latitude' => 6.93, 'longitude' => 79.85])->assertForbidden();
        $this->actingAs($this->responderOf($this->team('Fire Crew Kandy')))
            ->patch("/teams/{$colombo->id}/location", ['latitude' => 6.93, 'longitude' => 79.85])->assertForbidden();

        // Each team's form has its own error bag, so the mistake shows under the right form.
        $this->actingAs($this->fireOfficer)
            ->patch("/teams/{$colombo->id}/location", ['latitude' => 51.5, 'longitude' => -0.12])
            ->assertSessionHasErrorsIn("team{$colombo->id}", ['latitude', 'longitude']);
    }

    public function test_the_teams_page_shows_the_officers_own_teams(): void
    {
        $incident = $this->fire();
        $this->send($incident, $this->team('Fire Crew Colombo'));

        $this->actingAs($this->fireOfficer)->get('/department/teams')->assertOk()
            ->assertSee('Fire Crew Dehiwala')
            ->assertDontSee('Police Unit Colombo Central')
            ->assertSee('2 of 3')
            ->assertSee("Release from incident #{$incident->id}");

        foreach ([Role::Civilian, Role::Responder, Role::GovernmentOfficer] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/department/teams')->assertForbidden();
        }
    }

    public function test_the_incident_page_lists_the_teams_sent_for_everyone_who_can_open_it(): void
    {
        $incident = $this->fire();
        $this->send($incident, $this->team('Fire Crew Colombo'));

        // The reporter sees which team is coming, but not which officer sent it.
        $this->actingAs($incident->reporter)->get("/reports/{$incident->id}")->assertOk()
            ->assertSee('Fire Crew Colombo')
            ->assertSee('Working here now.')
            ->assertDontSee($this->fireOfficer->name)
            ->assertDontSee('Release');

        // The live endpoint sends the same list, so open pages update by themselves.
        $parts = $this->actingAs($incident->reporter)->getJson("/reports/{$incident->id}/live")->assertOk()->json();
        $this->assertStringContainsString('Fire Crew Colombo', $parts['teams']);
    }

    public function test_live_messages_go_to_the_team_its_department_and_the_incident(): void
    {
        Event::fake([TeamsChanged::class]);
        $incident = $this->fire();
        $colombo = $this->team('Fire Crew Colombo');

        $this->send($incident, $colombo);

        Event::assertDispatched(TeamsChanged::class, function (TeamsChanged $event) use ($incident, $colombo) {
            $channels = collect($event->broadcastOn())->map->name->all();

            return $channels === ["private-teams.{$colombo->id}", "private-departments.{$colombo->department_id}", "private-incidents.{$incident->id}"]
                && $event->broadcastWith() === ['action' => 'sent', 'incident' => $incident->id, 'teams' => ['Fire Crew Colombo']];
        });
    }
}
