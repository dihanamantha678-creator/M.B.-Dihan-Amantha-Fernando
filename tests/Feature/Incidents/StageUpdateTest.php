<?php

namespace Tests\Feature\Incidents;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\TeamStatus;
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
use Tests\TestCase;

/** Officers moving an incident through its stages (FR-41, FR-42, FR-43) and the log (FR-08). */
class StageUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $fireOfficer;

    protected function setUp(): void
    {
        parent::setUp();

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

    /** A verified fire, sent to Fire, Health and Police. */
    private function fire(): Incident
    {
        $incident = Incident::factory()->verified()->create([
            'disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id'),
        ]);
        $incident->routeToDepartments();

        return $incident;
    }

    /** A fire with Fire Crew Colombo (and any other named teams) working on it. */
    private function respondingFire(string ...$teams): Incident
    {
        $incident = $this->fire();
        $ids = ResponseTeam::whereIn('name', $teams ?: ['Fire Crew Colombo'])->pluck('response_team_id')->all();
        $this->actingAs($this->fireOfficer);
        $incident->dispatchTeams($ids, $this->fireOfficer);

        return $incident->fresh();
    }

    private function moveStage(User $officer, Incident $incident, IncidentStatus $to, ?string $note = null, ?IncidentStatus $from = null)
    {
        return $this->actingAs($officer)->patch("/reports/{$incident->id}/stage", [
            'from' => ($from ?? $incident->status)->value,
            'status' => $to->value,
            'note' => $note,
        ]);
    }

    public function test_a_department_officer_can_move_an_incident_to_its_next_stage(): void
    {
        $incident = $this->respondingFire();

        $this->moveStage($this->fireOfficer, $incident, IncidentStatus::AreaEvacuated, 'Shops along the street cleared.')
            ->assertRedirect("/reports/{$incident->id}")
            ->assertSessionHas('status', "Incident #{$incident->id} is now Area Evacuated.");

        $this->assertSame(IncidentStatus::AreaEvacuated, $incident->fresh()->status);

        // FR-43: old stage, new stage, officer, time and note. FR-08: the activity log.
        $this->assertDatabaseHas('status_updates', [
            'incident_id' => $incident->id,
            'from_status' => IncidentStatus::ResponseDispatched->value,
            'to_status' => IncidentStatus::AreaEvacuated->value,
            'updated_by' => $this->fireOfficer->id,
            'note' => 'Shops along the street cleared.',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'incident.status_changed',
            'user_id' => $this->fireOfficer->id,
            'description' => "Moved incident #{$incident->id} from Emergency Response Dispatched to Area Evacuated",
        ]);
    }

    public function test_area_evacuated_can_be_skipped(): void
    {
        $incident = $this->respondingFire();

        $this->moveStage($this->fireOfficer, $incident, IncidentStatus::UnderControl)->assertSessionHasNoErrors();

        $this->assertSame(IncidentStatus::UnderControl, $incident->fresh()->status);
    }

    public function test_only_the_stages_allowed_next_can_be_chosen(): void
    {
        $responding = $this->respondingFire();
        $this->moveStage($this->fireOfficer, $responding, IncidentStatus::Closed)
            ->assertSessionHasErrors(['status' => 'That stage can\'t come next.']);

        // Only sending a team moves an incident to Emergency Response Dispatched (FR-35),
        // and only the verification queue rejects (FR-17).
        $waiting = $this->fire();
        foreach ([IncidentStatus::ResponseDispatched, IncidentStatus::AreaEvacuated, IncidentStatus::Rejected] as $stage) {
            $this->moveStage($this->fireOfficer, $waiting, $stage)->assertSessionHasErrors('status');
        }

        $this->assertSame(IncidentStatus::ResponseDispatched, $responding->fresh()->status);
        $this->assertSame(IncidentStatus::UnderInvestigation, $waiting->fresh()->status);
    }

    public function test_closing_without_ever_sending_a_team_needs_a_note(): void
    {
        $incident = $this->fire();

        $this->moveStage($this->fireOfficer, $incident, IncidentStatus::Closed)
            ->assertSessionHasErrors(['note' => 'Say why it is closed without sending a team. The reporter sees this note.']);

        $this->moveStage($this->fireOfficer, $incident, IncidentStatus::Closed, 'False alarm: a controlled rubbish fire.')
            ->assertSessionHasNoErrors();
        $this->assertSame(IncidentStatus::Closed, $incident->fresh()->status);

        // The reporter sees the reason in the history.
        $this->actingAs($incident->reporter)->get("/reports/{$incident->id}")
            ->assertSee('False alarm: a controlled rubbish fire.');
    }

    public function test_closing_releases_the_teams_still_there(): void
    {
        $incident = $this->respondingFire('Fire Crew Colombo', 'Fire Crew Dehiwala');
        $this->moveStage($this->fireOfficer, $incident, IncidentStatus::UnderControl);

        $this->moveStage($this->fireOfficer, $incident->fresh(), IncidentStatus::Closed)
            ->assertSessionHas('status', "Incident #{$incident->id} is now Disaster Resolved / Closed. Its 2 teams are released.");

        $this->assertSame(0, $incident->dispatches()->ongoing()->count());
        $this->assertSame(0, ResponseTeam::where('status', TeamStatus::Busy)->count());
    }

    public function test_government_officers_can_update_any_incident(): void
    {
        $incident = $this->respondingFire();
        $govOfficer = User::factory()->create(['role' => Role::GovernmentOfficer]);

        $this->moveStage($govOfficer, $incident, IncidentStatus::UnderControl)->assertSessionHasNoErrors();

        $this->assertSame(IncidentStatus::UnderControl, $incident->fresh()->status);
    }

    public function test_nobody_else_can_update_the_stage(): void
    {
        $incident = $this->respondingFire(); // sent to Fire, Health and Police, not DMC

        $this->moveStage($this->officerOf('DMC'), $incident, IncidentStatus::UnderControl)->assertForbidden();
        $this->moveStage($incident->reporter, $incident, IncidentStatus::UnderControl)->assertForbidden();
        foreach ([Role::Responder, Role::Admin] as $role) {
            $this->moveStage(User::factory()->create(['role' => $role]), $incident, IncidentStatus::UnderControl)->assertForbidden();
        }
        $this->assertSame(IncidentStatus::ResponseDispatched, $incident->fresh()->status);

        // Not before verification (the queue decides that), and not after closing.
        $govOfficer = User::factory()->create(['role' => Role::GovernmentOfficer]);
        $this->moveStage($govOfficer, Incident::factory()->create(), IncidentStatus::Closed, 'No.')->assertForbidden();
        $closed = $this->fire();
        $closed->update(['status' => IncidentStatus::Closed]);
        $this->moveStage($govOfficer, $closed, IncidentStatus::Closed, 'Again.', IncidentStatus::UnderControl)->assertForbidden();
    }

    public function test_an_out_of_date_page_changes_nothing(): void
    {
        $incident = $this->respondingFire();
        // Another officer moved it on while this officer's page still showed Emergency Response Dispatched.
        $incident->changeStage(IncidentStatus::ResponseDispatched, IncidentStatus::UnderControl, $this->officerOf('POLICE'));

        $this->moveStage($this->fireOfficer, $incident, IncidentStatus::AreaEvacuated, null, IncidentStatus::ResponseDispatched)
            ->assertSessionHas('warning', 'Another officer has just moved this incident to Situation Under Control. Check the page and choose again.');

        $this->assertSame(IncidentStatus::UnderControl, $incident->fresh()->status);
        $this->assertSame(0, $incident->statusUpdates()->where('to_status', IncidentStatus::AreaEvacuated)->count());
    }

    public function test_the_panel_offers_only_the_next_stages(): void
    {
        $responding = $this->respondingFire();
        $html = $this->actingAs($this->fireOfficer)->get("/reports/{$responding->id}")->assertOk()
            ->assertSee('Update the stage')->getContent();
        $this->assertStringContainsString('id="stage-area_evacuated" value="area_evacuated"', $html);
        $this->assertStringContainsString('id="stage-under_control" value="under_control"', $html);
        $this->assertStringNotContainsString('id="stage-closed"', $html);

        // Under Investigation: closing is the only choice, so it is ticked, and it needs a note.
        $waiting = $this->fire();
        $html = $this->actingAs($this->fireOfficer)->get("/reports/{$waiting->id}")->getContent();
        $this->assertMatchesRegularExpression('/id="stage-closed" value="closed"\s+checked/', $html);
        $this->assertStringContainsString('(needed when closing)', $html);

        $this->actingAs($responding->reporter)->get("/reports/{$responding->id}")->assertDontSee('Update the stage');
    }

    public function test_the_live_parts_follow_who_is_looking(): void
    {
        $incident = $this->respondingFire();

        $officerParts = $this->actingAs($this->fireOfficer)->getJson("/reports/{$incident->id}/live")->json();
        $this->assertStringContainsString('Update the stage', $officerParts['stage']);
        $this->assertStringContainsString('Send a team', $officerParts['send']);

        $reporterParts = $this->actingAs($incident->reporter)->getJson("/reports/{$incident->id}/live")->json();
        $this->assertSame('', $reporterParts['stage']);
        $this->assertSame('', $reporterParts['send']);

        // Once it is closed the officer's panels go away too.
        $this->moveStage($this->fireOfficer, $incident, IncidentStatus::UnderControl);
        $this->moveStage($this->fireOfficer, $incident->fresh(), IncidentStatus::Closed);
        $closedParts = $this->actingAs($this->fireOfficer)->getJson("/reports/{$incident->id}/live")->json();
        $this->assertSame('', $closedParts['stage']);
        $this->assertSame('', $closedParts['send']);
    }

    public function test_the_reporter_is_told_in_plain_words(): void
    {
        $incident = $this->respondingFire();
        $this->moveStage($this->fireOfficer, $incident, IncidentStatus::UnderControl);

        $this->actingAs($incident->reporter)->getJson("/reports/{$incident->id}/live")
            ->assertJson(['message' => 'Update on your report: the situation is now under control.']);
    }

    public function test_government_officers_see_the_active_incidents_on_their_dashboard(): void
    {
        $incident = $this->respondingFire();
        $waiting = Incident::factory()->create(); // not verified yet: in the queue, not in this list

        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))->get('/dashboard')->assertOk()
            ->assertSee('Active incidents')
            ->assertSee("#{$incident->id} Fire")
            ->assertDontSee("#{$waiting->id} ");
    }
}
