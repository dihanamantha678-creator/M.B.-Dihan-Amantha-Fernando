<?php

namespace Tests\Feature\Live;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Events\IncidentReported;
use App\Events\IncidentStatusChanged;
use App\Events\IncidentVerified;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Live updates (Part 5): what is broadcast, to which channel, and the live parts of a report page (FR-44). */
class LiveUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->officer = User::factory()->create(['role' => Role::GovernmentOfficer]);
    }

    /** The channel names an event is sent on, for example ['private-verification']. */
    private function channelsOf(object $event): array
    {
        return array_map(fn ($channel) => $channel->name, $event->broadcastOn());
    }

    public function test_leaving_the_queue_is_sent_to_the_report_page_and_the_queue(): void
    {
        Event::fake([IncidentStatusChanged::class, IncidentVerified::class]);
        $report = Incident::factory()->create();

        $this->actingAs($this->officer)->post("/reports/{$report->id}/verify");

        Event::assertDispatched(IncidentStatusChanged::class, fn ($event) => $event->incident->is($report)
            && $event->from === IncidentStatus::Reported
            && $this->channelsOf($event) === ["private-incidents.{$report->id}", 'private-verification']);
    }

    public function test_later_stage_changes_go_only_to_the_report_page(): void
    {
        Event::fake([IncidentStatusChanged::class]);
        $incident = Incident::factory()->verified()->create();

        $incident->moveTo(IncidentStatus::ResponseDispatched, $this->officer);

        Event::assertDispatched(IncidentStatusChanged::class,
            fn ($event) => $this->channelsOf($event) === ["private-incidents.{$incident->id}"]);
    }

    public function test_the_message_carries_no_personal_details(): void
    {
        $waiting = Incident::factory()->create();
        $verified = Incident::factory()->verified()->create(['description' => 'Private details about my family']);

        $sent = (new IncidentStatusChanged($verified, IncidentStatus::Reported))->broadcastWith();

        $this->assertSame(['id', 'status', 'label', 'waiting', 'department_waiting'], array_keys($sent));
        $this->assertSame('Under Investigation', $sent['label']);
        $this->assertSame(1, $sent['waiting']); // only $waiting is still in the queue
        $this->assertStringNotContainsString('family', json_encode($sent));
    }

    public function test_a_civilian_report_is_announced_to_the_queue_but_an_officer_report_is_not(): void
    {
        Event::fake([IncidentReported::class, IncidentVerified::class]);
        $flood = DisasterType::create(['name' => 'Flood', 'slug' => 'flood', 'alert_radius_km' => 10]);
        $form = [
            'disaster_type_id' => $flood->id, 'severity' => 3, 'description' => 'Water is rising near the bridge.',
            'district' => 'Colombo', 'latitude' => 6.9147, 'longitude' => 79.8520, 'location_note' => 'Kollupitiya',
        ];

        $this->actingAs(User::factory()->create())->post('/reports', $form);
        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer]))->post('/reports', $form);

        Event::assertDispatchedTimes(IncidentReported::class, 1);
        Event::assertDispatched(IncidentReported::class, fn ($event) => $this->channelsOf($event) === ['private-verification']
            && $event->broadcastAs() === 'report.created');
    }

    public function test_the_live_parts_show_the_new_stage(): void
    {
        $report = Incident::factory()->create();

        $this->actingAs($report->reporter)->getJson("/reports/{$report->id}/live")
            ->assertOk()
            ->assertJson(['status' => 'reported', 'label' => 'Reported', 'reviewable' => false])
            ->assertJsonStructure(['progress', 'history']);

        $this->actingAs($this->officer)->post("/reports/{$report->id}/verify", ['note' => 'Checked with the police.']);

        $parts = $this->actingAs($report->reporter)->getJson("/reports/{$report->id}/live")->json();
        $this->assertSame('Under Investigation', $parts['label']);
        $this->assertStringContainsString('Stage 2 of 6: Under Investigation', $parts['progress']);
        $this->assertStringContainsString('Checked with the police.', $parts['history']);
        $this->assertStringNotContainsString($this->officer->name, $parts['history']); // officers' names stay hidden from civilians
        $this->assertSame('A government officer checked your report and verified it. It is now Under Investigation.', $parts['message']);
    }

    public function test_the_message_is_worded_for_the_person_looking(): void
    {
        $report = Incident::factory()->create();
        $this->actingAs($this->officer)->post("/reports/{$report->id}/reject", ['reason' => 'No accident was found here.']);

        $this->actingAs($report->reporter)->getJson("/reports/{$report->id}/live")
            ->assertJson(['message' => 'A government officer checked your report and did not accept it. The reason is shown below.']);

        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer]))->getJson("/reports/{$report->id}/live")
            ->assertJson(['message' => 'This report is now Rejected.']);
    }

    public function test_only_people_who_can_open_the_report_get_its_live_parts(): void
    {
        $report = Incident::factory()->create();

        $this->actingAs(User::factory()->create())->getJson("/reports/{$report->id}/live")->assertForbidden();
    }

    public function test_the_decision_panel_closes_once_another_officer_decides(): void
    {
        $report = Incident::factory()->create();

        $this->actingAs($this->officer)->getJson("/reports/{$report->id}/live")->assertJson(['reviewable' => true]);

        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))->post("/reports/{$report->id}/verify");

        $this->actingAs($this->officer)->getJson("/reports/{$report->id}/live")->assertJson(['reviewable' => false]);
    }

    public function test_only_pages_for_logged_in_users_open_a_live_connection(): void
    {
        $this->get('/login')->assertDontSee('name="dmeas-live"', false);

        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertSee('<meta name="dmeas-live" content="on">', false)
            ->assertSee('data-live-status', false);
    }
}
