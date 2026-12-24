<?php

namespace Tests\Feature\Incidents;

use App\Enums\IncidentStatus;
use App\Enums\LocationSource;
use App\Enums\Role;
use App\Enums\Severity;
use App\Events\IncidentVerified;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Tests\TestCase;

/** C03 disaster report submission (FR-10, FR-11, FR-13, FR-16, FR-18) and who may see a report (NFR-07). */
class ReportIncidentTest extends TestCase
{
    use RefreshDatabase;

    private DisasterType $flood;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([IncidentVerified::class]);
        $this->flood = DisasterType::create(['name' => 'Flood', 'slug' => 'flood', 'alert_radius_km' => 10]);
    }

    private function reportForm(array $overrides = []): array
    {
        return array_merge([
            'disaster_type_id' => $this->flood->id,
            'severity' => 3,
            'description' => 'Water is rising fast near the canal bridge.',
            'district' => 'Colombo',
            'latitude' => 6.9147,
            'longitude' => 79.8520,
            'location_note' => 'Kollupitiya, near the railway line',
            'location_source' => 'gps',
            'location_accuracy' => 25,
        ], $overrides);
    }

    public function test_civilians_and_officers_can_open_the_form_but_responders_cannot(): void
    {
        $this->actingAs(User::factory()->create())->get('/reports/new')->assertOk()->assertSee('Report an emergency');
        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))->get('/reports/new')->assertOk();
        $this->actingAs(User::factory()->create(['role' => Role::Responder]))->get('/reports/new')->assertForbidden();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/reports/new')->assertRedirect(route('login'));
    }

    public function test_a_civilian_report_waits_in_the_queue_as_reported(): void
    {
        $civilian = User::factory()->create();

        $response = $this->actingAs($civilian)->post('/reports', $this->reportForm());

        $incident = Incident::firstOrFail();
        $response->assertRedirect(route('incidents.show', $incident));

        $this->assertSame(IncidentStatus::Reported, $incident->status);
        $this->assertSame(Severity::Serious, $incident->severity);
        $this->assertTrue($incident->reporter()->is($civilian));
        $this->assertNull($incident->verified_at);

        // History starts with one row: nothing -> Reported.
        $this->assertCount(1, $incident->statusUpdates);
        $this->assertNull($incident->statusUpdates->first()->from_status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'incident.reported', 'subject_id' => $incident->id]);
        Event::assertNotDispatched(IncidentVerified::class);
    }

    public function test_an_officer_report_is_verified_automatically(): void
    {
        $officer = User::factory()->create(['role' => Role::DepartmentOfficer]);

        $this->actingAs($officer)->post('/reports', $this->reportForm());

        $incident = Incident::firstOrFail();
        $this->assertSame(IncidentStatus::UnderInvestigation, $incident->status);
        $this->assertSame($officer->id, $incident->verified_by);
        $this->assertNotNull($incident->verified_at);
        $this->assertCount(2, $incident->statusUpdates); // Reported, then Under Investigation
        $this->assertDatabaseHas('activity_logs', ['action' => 'incident.verified', 'subject_id' => $incident->id]);
        Event::assertDispatched(IncidentVerified::class, fn ($event) => $event->incident->is($incident));
    }

    public function test_without_gps_the_district_centre_is_used_with_the_written_place(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->reportForm(['latitude' => '', 'longitude' => '']))
            ->assertSessionHasNoErrors();

        $incident = Incident::firstOrFail();
        $this->assertEquals(6.9271, (float) $incident->latitude);   // Colombo district centre
        $this->assertEquals(79.8612, (float) $incident->longitude);
        $this->assertSame('Kollupitiya, near the railway line', $incident->location_note);
        $this->assertSame(LocationSource::DistrictCentre, $incident->location_source);
        $this->assertNull($incident->location_accuracy_m);

        // The report page must not pretend the district centre is the exact spot.
        $this->get("/reports/{$incident->id}")
            ->assertSee('District centre only')
            ->assertSee('This pin is only rough');
    }

    public function test_a_device_position_is_saved_with_its_accuracy(): void
    {
        $this->actingAs(User::factory()->create())->post('/reports', $this->reportForm());

        $incident = Incident::firstOrFail();
        $this->assertSame(LocationSource::Gps, $incident->location_source);
        $this->assertSame(25, $incident->location_accuracy_m);
        $this->assertFalse($incident->hasRoughLocation());

        $this->get("/reports/{$incident->id}")
            ->assertSee('accurate to about 25 m')
            ->assertDontSee('This pin is only rough');
    }

    public function test_a_rough_device_position_needs_a_road_or_landmark(): void
    {
        $user = User::factory()->create();
        $rough = ['location_accuracy' => 3200, 'location_note' => ''];

        $this->actingAs($user)->post('/reports', $this->reportForm($rough))
            ->assertSessionHasErrors(['location_note' => 'Your location is only rough. Write the nearest road or landmark so officers can find the place.']);
        $this->assertSame(0, Incident::count());

        $this->post('/reports', $this->reportForm(['location_accuracy' => 3200]))->assertSessionHasNoErrors();

        $incident = Incident::firstOrFail();
        $this->assertTrue($incident->hasRoughLocation());
        $this->assertSame('3.2 km', $incident->locationAccuracyText());
    }

    public function test_typed_coordinates_have_no_accuracy(): void
    {
        // No JavaScript: nothing fills location_source, so the numbers were typed by hand.
        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->reportForm(['location_source' => '', 'location_accuracy' => 40]));

        $incident = Incident::firstOrFail();
        $this->assertSame(LocationSource::Typed, $incident->location_source);
        $this->assertNull($incident->location_accuracy_m);
    }

    public function test_the_page_cannot_claim_a_district_centre_with_real_coordinates(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->reportForm(['location_source' => 'district']))
            ->assertSessionHasErrors('location_source');
    }

    public function test_without_gps_a_written_place_is_required(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->reportForm(['latitude' => '', 'longitude' => '', 'location_note' => '']))
            ->assertSessionHasErrors('location_note');

        $this->assertSame(0, Incident::count());
    }

    public function test_incomplete_or_wrong_reports_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->reportForm([
                'disaster_type_id' => '',
                'severity' => 6,
                'description' => 'Help',
                'latitude' => 51.5,     // London
                'longitude' => -0.12,
            ]))
            ->assertSessionHasErrors(['disaster_type_id', 'severity', 'description', 'latitude', 'longitude']);

        $this->assertSame(0, Incident::count());
    }

    public function test_responders_cannot_send_a_report(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Responder]))
            ->post('/reports', $this->reportForm())
            ->assertForbidden();

        $this->assertSame(0, Incident::count());
    }

    public function test_my_reports_lists_only_my_own_reports(): void
    {
        $me = User::factory()->create();
        $someoneElse = User::factory()->create();
        $this->actingAs($me)->post('/reports', $this->reportForm(['location_note' => 'My street']));
        $this->actingAs($someoneElse)->post('/reports', $this->reportForm(['location_note' => 'Another street']));

        $this->actingAs($me)->get('/reports')
            ->assertOk()
            ->assertSee('My street')
            ->assertDontSee('Another street');
    }

    public function test_only_the_reporter_and_officers_can_open_a_report(): void
    {
        $reporter = User::factory()->create();
        $this->actingAs($reporter)->post('/reports', $this->reportForm());
        $incident = Incident::firstOrFail();

        $this->actingAs($reporter)->get("/reports/{$incident->id}")->assertOk()->assertSee('Stage 1 of 6: Reported');
        $this->actingAs(User::factory()->create())->get("/reports/{$incident->id}")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))->get("/reports/{$incident->id}")
            ->assertOk()
            ->assertSee($reporter->name);
    }

    public function test_report_text_is_escaped(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->reportForm(['description' => '<script>alert(1)</script> water rising']));

        $this->get('/reports/'.Incident::firstOrFail()->id)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_the_dashboard_button_now_opens_the_report_form(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertSee('href="'.route('incidents.create').'"', false);
    }

    public function test_a_status_cannot_skip_the_allowed_order(): void
    {
        $this->actingAs($reporter = User::factory()->create())->post('/reports', $this->reportForm());
        $incident = Incident::firstOrFail();

        $this->expectException(InvalidArgumentException::class);
        $incident->moveTo(IncidentStatus::Closed, $reporter);
    }
}
