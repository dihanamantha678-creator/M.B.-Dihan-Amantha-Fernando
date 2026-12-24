<?php

namespace Tests\Feature\Alerts;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The notification centre (C06: FR-27, FR-28) and updates when an incident moves on (FR-29). */
class AlertCentreTest extends TestCase
{
    use RefreshDatabase;

    private User $govOfficer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class]);
        $this->govOfficer = User::factory()->create(['role' => Role::GovernmentOfficer]);
    }

    /** A person living 0.5 km from the factory's incident point in Colombo. */
    private function neighbour(array $attributes = []): User
    {
        return User::factory()->create(['latitude' => 6.9192, 'longitude' => 79.8520, ...$attributes]);
    }

    private function fire(array $attributes = []): Incident
    {
        return Incident::factory()->create([
            'disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id'),
            ...$attributes,
        ]);
    }

    public function test_the_alerts_page_shows_each_alert_in_full(): void
    {
        $person = $this->neighbour(['phone' => '0771234567']);
        $fire = $this->fire();
        $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/verify");

        $this->actingAs($person)->get('/alerts')->assertOk()
            ->assertSee('Fire near your home')
            ->assertSee($fire->placeName())
            ->assertSee('500 m from your home')
            ->assertSee('What to do:')
            ->assertSee(DisasterType::where('slug', 'fire')->value('safety_instructions'))
            ->assertSee('A text message was also sent to 0771234567.')
            ->assertSee('Show on map')
            ->assertSee('Mark all as read (1)');
    }

    public function test_the_bell_and_the_dashboard_show_what_is_unread(): void
    {
        $person = $this->neighbour();
        $this->actingAs($this->govOfficer)->post("/reports/{$this->fire()->id}/verify");

        $this->actingAs($person)->get('/dashboard')->assertOk()
            ->assertSee('data-live-bell="'.$person->id.'"', false)
            ->assertSee('1<span class="visually-hidden"> unread</span>', false)
            ->assertSee('You have 1 unread alert about incidents near your home.');

        $person->unreadNotifications()->update(['read_at' => now()]);

        $this->actingAs($person)->get('/dashboard')->assertOk()
            ->assertDontSee('<span class="visually-hidden"> unread</span>', false)
            ->assertDontSee('unread alert about incidents');
    }

    public function test_people_without_a_home_location_are_told_to_add_one(): void
    {
        $this->actingAs(User::factory()->create())->get('/alerts')->assertOk()
            ->assertSee('No alerts yet.')
            ->assertSee('Add your home location on your');
    }

    public function test_alerts_can_be_marked_as_read_one_at_a_time_or_all_together(): void
    {
        $person = $this->neighbour();
        foreach ([$this->fire(), $this->fire()] as $fire) {
            $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/verify");
        }
        [$first, $second] = $person->notifications()->get();

        $this->actingAs($person)->from('/alerts')->patch("/alerts/{$first->id}/read")->assertRedirect('/alerts');
        $this->assertNotNull($first->fresh()->read_at);
        $this->assertNull($second->fresh()->read_at);

        $this->actingAs($person)->from('/alerts')->post('/alerts/read-all')
            ->assertSessionHas('status', 'All alerts are marked as read.');
        $this->assertSame(0, $person->unreadNotifications()->count());

        // Read alerts stay in the history (FR-27).
        $this->actingAs($person)->get('/alerts')->assertOk()
            ->assertSee('Fire near your home')
            ->assertDontSee('Mark all as read')
            ->assertDontSee('>Mark as read<', false);
    }

    public function test_nobody_can_reach_someone_elses_alerts(): void
    {
        $person = $this->neighbour();
        $this->actingAs($this->govOfficer)->post("/reports/{$this->fire()->id}/verify");
        $alert = $person->notifications()->sole();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->patch("/alerts/{$alert->id}/read")->assertNotFound();
        $this->actingAs($stranger)->get('/alerts')->assertDontSee('Fire near your home');
        $this->assertNull($alert->fresh()->read_at);

        $this->post('/logout');
        $this->get('/alerts')->assertRedirect('/login');
    }

    public function test_the_reporter_hears_when_their_report_is_verified(): void
    {
        $fire = $this->fire();

        $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/verify");

        $update = $fire->reporter->notifications()->sole();
        $this->assertSame('update', $update->type);
        $this->assertSame("Your report #{$fire->id}", $update->data['title']);
        $this->assertSame('It was verified by a government officer and sent to the departments that handle it.', $update->data['message']);

        $this->actingAs($fire->reporter)->get('/alerts')
            ->assertSee("Open report #{$fire->id}");
    }

    public function test_a_rejected_report_tells_the_reporter_why_and_alerts_nobody(): void
    {
        $neighbour = $this->neighbour();
        $fire = $this->fire();

        $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/reject", ['reason' => 'The photo shows a controlled burn.']);

        $this->assertSame('It was not accepted. Reason: The photo shows a controlled burn.',
            $fire->reporter->notifications()->sole()->data['message']);
        $this->assertSame(0, $neighbour->notifications()->count());
        $this->assertSame(0, $fire->alerts()->count());
    }

    /**
     * A real report starts with a "Reported" record made by the reporter. Bug found on 20 Dec:
     * the listener read that first record as "who made this change", decided the reporter had
     * made it themselves, and told them nothing.
     */
    private function sentLikeARealReport(Incident $incident): Incident
    {
        $incident->statusUpdates()->create([
            'from_status' => null,
            'to_status' => IncidentStatus::Reported,
            'updated_by' => $incident->reported_by,
        ]);

        return $incident;
    }

    public function test_the_reporter_of_a_real_report_hears_every_stage_and_the_right_reason(): void
    {
        $fire = $this->sentLikeARealReport($this->fire());
        $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/verify");
        $this->actingAs($this->govOfficer)->patch("/reports/{$fire->id}/stage", [
            'from' => IncidentStatus::UnderInvestigation->value,
            'status' => IncidentStatus::Closed->value,
            'note' => 'Put out by the fire service.',
        ]);

        $this->assertEqualsCanonicalizing([
            'It was verified by a government officer and sent to the departments that handle it.',
            'It is closed: the situation is resolved.',
        ], $fire->reporter->notifications()->get()->pluck('data.message')->all());

        $other = $this->sentLikeARealReport($this->fire());
        $this->actingAs($this->govOfficer)->post("/reports/{$other->id}/reject", ['reason' => 'The photo shows a controlled burn.']);

        $this->assertSame('It was not accepted. Reason: The photo shows a controlled burn.',
            $other->reporter->notifications()->sole()->data['message']);
    }

    public function test_the_civilian_dashboard_and_my_reports_refresh_on_their_own_updates(): void
    {
        $person = $this->neighbour();

        $this->actingAs($person)->get('/reports')->assertOk()
            ->assertSee('data-live-refresh="App.Models.User.'.$person->id.'" data-live-events="notification"', false)
            ->assertSee('data-live-part="reports"', false);

        // The dashboard also listens to the map (8.3): an incident changing stage, or an admin
        // editing a shelter or hospital (8.5), refreshes "Am I safe?" and "Nearest help".
        $this->actingAs($person)->get('/dashboard')->assertOk()
            ->assertSee('data-live-refresh="App.Models.User.'.$person->id.' map" data-live-events="notification map.changed"', false)
            ->assertSee('data-live-part="reports"', false)
            ->assertSee('data-live-part="unread"', false)
            ->assertSee('data-live-part="safety"', false)
            ->assertSee('data-live-part="help"', false);
    }

    public function test_neighbours_hear_about_later_stages_but_not_the_officer_who_made_the_change(): void
    {
        $neighbour = $this->neighbour();
        $officer = User::factory()->create(['role' => Role::GovernmentOfficer, 'latitude' => 6.9150, 'longitude' => 79.8520]);
        $fire = $this->fire();
        $this->actingAs($officer)->post("/reports/{$fire->id}/verify");

        $this->actingAs($officer)->patch("/reports/{$fire->id}/stage", [
            'from' => IncidentStatus::UnderInvestigation->value,
            'status' => IncidentStatus::Closed->value,
            'note' => 'The fire service put it out.',
        ])->assertSessionHasNoErrors();

        $update = $neighbour->notifications()->where('type', 'update')->sole();
        $this->assertSame("The incident at {$fire->placeName()} is resolved and closed.", $update->data['message']);
        $this->assertContains('It is closed: the situation is resolved.',
            $fire->reporter->notifications()->get()->pluck('data.message'));

        // The officer lives nearby too: alerted once when it was verified, never told about their own change.
        $this->assertSame(['alert'], $officer->notifications()->pluck('type')->all());
    }
}
