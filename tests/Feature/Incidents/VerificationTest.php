<?php

namespace Tests\Feature\Incidents;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Events\IncidentVerified;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** The verification queue (FR-16), verify or reject (FR-17) and duplicates (FR-19). */
class VerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([IncidentVerified::class]);
        $this->officer = User::factory()->create(['role' => Role::GovernmentOfficer]);
    }

    public function test_only_government_officers_can_open_the_queue(): void
    {
        $this->actingAs($this->officer)->get('/verification')->assertOk()->assertSee('Verification queue');

        foreach ([Role::Civilian, Role::Responder, Role::DepartmentOfficer, Role::Admin] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/verification')->assertForbidden();
        }
    }

    public function test_the_queue_shows_waiting_reports_most_serious_first(): void
    {
        Incident::factory()->create(['severity' => 1, 'location_note' => 'Minor Street']);
        Incident::factory()->create(['severity' => 5, 'location_note' => 'Critical Street']);
        Incident::factory()->verified()->create(['location_note' => 'Verified Street']);

        $this->actingAs($this->officer)->get('/verification')
            ->assertSeeInOrder(['Critical Street', 'Minor Street'])
            ->assertDontSee('Verified Street');
    }

    public function test_the_queue_can_be_filtered_by_district(): void
    {
        Incident::factory()->create(['location_note' => 'Colombo Street']);
        Incident::factory()->at(6.0336, 80.2197, 'Galle')->create(['location_note' => 'Galle Street']);

        $this->actingAs($this->officer)->get('/verification?district=Galle')
            ->assertSee('Galle Street')
            ->assertDontSee('Colombo Street');
    }

    public function test_an_officer_can_verify_a_report(): void
    {
        $report = Incident::factory()->create();

        $this->actingAs($this->officer)
            ->post("/reports/{$report->id}/verify", ['note' => 'Confirmed by phone with the reporter.'])
            ->assertRedirect(route('verification.index'))
            ->assertSessionHas('status', "Report #{$report->id} verified. It is now Under Investigation.");

        $report->refresh();
        $this->assertSame(IncidentStatus::UnderInvestigation, $report->status);
        $this->assertSame($this->officer->id, $report->verified_by);
        $this->assertNotNull($report->verified_at);
        $this->assertDatabaseHas('status_updates', [
            'incident_id' => $report->id,
            'from_status' => 'reported',
            'to_status' => 'under_investigation',
            'updated_by' => $this->officer->id,
            'note' => 'Confirmed by phone with the reporter.',
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'incident.verified', 'subject_id' => $report->id]);
        Event::assertDispatched(IncidentVerified::class);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $report = Incident::factory()->create();

        $this->actingAs($this->officer)
            ->post("/reports/{$report->id}/reject", ['reason' => ''])
            ->assertSessionHasErrors(['reason' => 'Write why this report is rejected. The reporter will see it.']);

        $this->assertSame(IncidentStatus::Reported, $report->fresh()->status);
    }

    public function test_a_rejected_report_shows_the_reason_to_the_reporter(): void
    {
        $reporter = User::factory()->create();
        $report = Incident::factory()->create(['reported_by' => $reporter->id]);

        $this->actingAs($this->officer)
            ->post("/reports/{$report->id}/reject", ['reason' => 'No flooding was found at this place.'])
            ->assertRedirect(route('verification.index'));

        $report->refresh();
        $this->assertSame(IncidentStatus::Rejected, $report->status);
        $this->assertSame('No flooding was found at this place.', $report->rejection_reason);
        $this->assertDatabaseHas('status_updates', ['incident_id' => $report->id, 'to_status' => 'rejected', 'note' => 'No flooding was found at this place.']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'incident.rejected', 'subject_id' => $report->id]);
        Event::assertNotDispatched(IncidentVerified::class);

        $this->actingAs($reporter)->get("/reports/{$report->id}")
            ->assertSee('Not accepted: No flooding was found at this place.');
    }

    public function test_a_report_cannot_be_handled_twice(): void
    {
        $report = Incident::factory()->create();
        $secondOfficer = User::factory()->create(['role' => Role::GovernmentOfficer]);

        $this->actingAs($this->officer)->post("/reports/{$report->id}/verify");

        // The second officer opened the same report before the first one clicked.
        $this->actingAs($secondOfficer)
            ->post("/reports/{$report->id}/reject", ['reason' => 'Looks like a false report.'])
            ->assertRedirect(route('incidents.show', $report))
            ->assertSessionHas('warning', "Report #{$report->id} was already handled by another officer: it is now Under Investigation.");

        $this->assertSame(IncidentStatus::UnderInvestigation, $report->fresh()->status);
        $this->assertSame(1, $report->statusUpdates()->count());
    }

    public function test_other_roles_cannot_verify_or_reject(): void
    {
        $report = Incident::factory()->create();

        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer]))
            ->post("/reports/{$report->id}/verify")->assertForbidden();
        $this->actingAs($report->reporter)
            ->post("/reports/{$report->id}/reject", ['reason' => 'I want it removed.'])->assertForbidden();

        $this->assertSame(IncidentStatus::Reported, $report->fresh()->status);
    }

    public function test_a_report_can_be_rejected_as_a_duplicate_of_a_nearby_incident(): void
    {
        $existing = Incident::factory()->verified()->create(['location_note' => 'Existing Street']);
        $report = Incident::factory()->at(6.9200, 79.8550)->create(); // about 700 m away

        // The officer sees the nearby flood as a possible match.
        $this->actingAs($this->officer)->get("/reports/{$report->id}")
            ->assertSee('Is this the same incident as one of these?')
            ->assertSee('Existing Street');

        $this->post("/reports/{$report->id}/reject", ['duplicate_of_id' => $existing->id])
            ->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertSame(IncidentStatus::Rejected, $report->status);
        $this->assertSame($existing->id, $report->duplicate_of_id);
        $this->assertSame("Same incident as report #{$existing->id}, which officers are already handling.", $report->rejection_reason);
    }

    public function test_only_a_nearby_incident_of_the_same_type_counts_as_a_duplicate(): void
    {
        $fire = DisasterType::create(['name' => 'Fire', 'slug' => 'fire', 'alert_radius_km' => 2]);
        $far = Incident::factory()->verified()->at(6.0336, 80.2197, 'Galle')->create(['location_note' => 'Far Street']);
        $otherType = Incident::factory()->verified()->create(['disaster_type_id' => $fire->id, 'location_note' => 'Fire Street']);
        $report = Incident::factory()->create();

        $this->assertCount(0, $report->duplicateCandidates());

        $this->actingAs($this->officer)->get("/reports/{$report->id}")
            ->assertDontSee('Is this the same incident as one of these?');

        // Sending another id by hand is refused.
        $this->post("/reports/{$report->id}/reject", ['duplicate_of_id' => $far->id])
            ->assertSessionHasErrors('duplicate_of_id');
        $this->post("/reports/{$report->id}/reject", ['duplicate_of_id' => $otherType->id])
            ->assertSessionHasErrors('duplicate_of_id');
    }

    public function test_the_decision_panel_shows_only_for_government_officers_while_waiting(): void
    {
        $waiting = Incident::factory()->create();
        $verified = Incident::factory()->verified()->create();

        $this->actingAs($this->officer)->get("/reports/{$waiting->id}")->assertSee('Your decision');
        $this->actingAs($this->officer)->get("/reports/{$verified->id}")->assertDontSee('Your decision');
        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer]))
            ->get("/reports/{$waiting->id}")->assertDontSee('Your decision');
    }

    public function test_the_navbar_shows_how_many_reports_are_waiting(): void
    {
        Incident::factory()->count(3)->create();

        $this->actingAs($this->officer)->get('/dashboard')
            ->assertSee('href="'.route('verification.index').'"', false)
            ->assertSee('3<span class="visually-hidden"> waiting</span>', false);
    }
}
