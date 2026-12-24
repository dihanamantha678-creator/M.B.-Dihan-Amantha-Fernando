<?php

namespace Tests\Feature\Messages;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Events\IncidentRouted;
use App\Events\IncidentShared;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\IncidentShare;
use App\Models\User;
use App\Notifications\Channels\SimulatedSmsChannel;
use App\Notifications\IncidentSharedWithDepartment;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\ResponseTeamSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Sharing an incident with another department (FR-64): who may, what changes, and who is told. */
class ShareIncidentTest extends TestCase
{
    use RefreshDatabase;

    private User $fireOfficer;

    private Incident $incident;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class, ResponseTeamSeeder::class]);
        $this->fireOfficer = $this->officerOf('FIRE');

        // A verified fire in Pettah, sent to Fire, Health and Police by the routing rules.
        // Local Government is not on it: that is the department it gets shared with below.
        $this->incident = Incident::factory()->verified()->at(6.9366, 79.8500)->create([
            'disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id'),
            'location_note' => 'Pettah market',
        ]);
        $this->incident->routeToDepartments();
    }

    private function officerOf(string $code, array $attributes = []): User
    {
        return User::factory()->create([
            'role' => Role::DepartmentOfficer,
            'department_id' => $this->department($code)->id,
            ...$attributes,
        ]);
    }

    private function department(string $code): Department
    {
        return Department::where('code', $code)->firstOrFail();
    }

    private function shareAs(User $as, string $code = 'LOCALGOV', ?string $note = 'Shop owners need a shelter for tonight.')
    {
        return $this->actingAs($as)->post("/reports/{$this->incident->id}/shares", [
            'department_id' => $this->department($code)->id,
            'share_note' => $note,
        ]);
    }

    public function test_officers_of_its_departments_and_government_officers_can_share_it_while_it_is_being_handled(): void
    {
        $allowed = [$this->fireOfficer, $this->officerOf('HEALTH'), User::factory()->create(['role' => Role::GovernmentOfficer])];
        $refused = [
            $this->officerOf('LOCALGOV'), // not on the incident yet
            User::factory()->create(['role' => Role::Admin]),
            User::factory()->create(['role' => Role::Responder]),
            $this->incident->reporter,
        ];

        foreach ($allowed as $user) {
            $this->assertTrue(Gate::forUser($user)->allows('share', $this->incident), "{$user->role->value} should be able to share");
        }
        foreach ($refused as $user) {
            $this->assertFalse(Gate::forUser($user)->allows('share', $this->incident), "{$user->role->value} should not be able to share");
            $this->shareAs($user)->assertForbidden();
        }

        // Not before it is verified, and not once it is closed.
        foreach ([IncidentStatus::Reported, IncidentStatus::Closed] as $status) {
            $this->incident->update(['status' => $status]);
            $this->assertFalse(Gate::forUser($this->fireOfficer)->allows('share', $this->incident->fresh()));
        }
        $this->shareAs($this->fireOfficer)->assertForbidden();
        $this->assertSame(0, IncidentShare::count());
    }

    public function test_sharing_adds_the_department_so_the_incident_shows_in_its_list(): void
    {
        $localGovOfficer = $this->officerOf('LOCALGOV');

        $this->shareAs($this->fireOfficer)
            ->assertRedirect("/reports/{$this->incident->id}")
            ->assertSessionHas('status', 'Shared with Local Government Authorities. 1 officer told.');

        $share = IncidentShare::sole();
        $this->assertSame($this->fireOfficer->id, $share->shared_by);
        $this->assertSame('Shop owners need a shelter for tonight.', $share->note);
        $this->assertTrue($this->incident->departments()->whereKey($share->department_id)->exists());
        $this->assertDatabaseHas('activity_logs', ['action' => 'incident.shared', 'description' => "Shared incident #{$this->incident->id} with LOCALGOV"]);

        // In Local Government's list, marked as shared, with who asked and why.
        $this->actingAs($localGovOfficer)->get('/department/incidents')
            ->assertOk()
            ->assertSee("Open incident #{$this->incident->id}")
            ->assertSee('Shared with your department by '.$this->fireOfficer->name.', Fire and Rescue Services')
            ->assertSee('Shop owners need a shelter for tonight.');

        // Fire's list still has it, without the mark: Fire got it from the routing rules.
        $this->actingAs($this->fireOfficer)->get('/department/incidents')
            ->assertSee("Open incident #{$this->incident->id}")
            ->assertDontSee('Shared with your department');
    }

    public function test_the_new_department_can_then_send_teams_and_read_the_thread(): void
    {
        $localGovOfficer = $this->officerOf('LOCALGOV');
        $this->assertFalse(Gate::forUser($localGovOfficer)->allows('readThread', $this->incident));

        $this->incident->shareWith($this->department('LOCALGOV'), $this->fireOfficer);
        $incident = $this->incident->fresh();

        $this->assertTrue(Gate::forUser($localGovOfficer)->allows('sendTeams', $incident));
        $this->assertTrue(Gate::forUser($localGovOfficer)->allows('readThread', $incident));
        $this->assertTrue(Gate::forUser($localGovOfficer)->allows('updateStage', $incident));

        // Its officers can share it on too, with a department still not on it.
        $this->assertTrue(Gate::forUser($localGovOfficer)->allows('share', $incident));
    }

    public function test_the_new_departments_officers_are_told_in_every_way(): void
    {
        Notification::fake();
        $told = $this->officerOf('LOCALGOV', ['phone' => '0771234567']);
        $inactive = $this->officerOf('LOCALGOV', ['is_active' => false]);
        $otherDepartment = $this->officerOf('HEALTH');

        $this->shareAs($this->fireOfficer, note: "Shop owners need a shelter for tonight.\nAbout 20 people.");

        Notification::assertSentTo($told, IncidentSharedWithDepartment::class, function ($note, $channels) use ($told) {
            $this->assertContains('database', $channels);
            $this->assertContains('mail', $channels);
            $this->assertContains(SimulatedSmsChannel::class, $channels);

            $data = $note->toArray($told);
            $this->assertSame("Shared with your department: Fire report #{$this->incident->id}", $data['title']);
            $this->assertSame($this->fireOfficer->name, $data['sender']);
            $this->assertSame('Fire and Rescue Services', $data['sender_work']);
            $this->assertSame('Shop owners need a shelter for tonight. About 20 people.', $data['note']);

            $mail = $note->toMail($told);
            $this->assertSame("DMEAS: Fire report #{$this->incident->id} shared with Local Government Authorities", $mail->subject);
            $this->assertContains('Shop owners need a shelter for tonight.', $mail->introLines);
            $this->assertContains('About 20 people.', $mail->introLines);
            $this->assertSame('Open the incident', $mail->actionText);

            $sms = $note->toSms($told);
            $this->assertLessThanOrEqual(160, mb_strlen($sms));
            $this->assertStringStartsWith("DMEAS: Fire report #{$this->incident->id} in Pettah market, Colombo was shared with your department", $sms);

            return true;
        });
        Notification::assertNotSentTo($inactive, IncidentSharedWithDepartment::class);
        Notification::assertNotSentTo($otherDepartment, IncidentSharedWithDepartment::class);
        Notification::assertNotSentTo($this->fireOfficer, IncidentSharedWithDepartment::class);
    }

    public function test_a_department_with_no_officer_accounts_still_gets_it_and_the_sharer_is_told_so(): void
    {
        $this->shareAs($this->fireOfficer, 'DMC')
            ->assertSessionHas('status', 'Shared with Disaster Management Centre. Nobody in that department has an officer account yet, so nobody was told.');

        $this->assertTrue($this->incident->departments()->whereKey($this->department('DMC')->id)->exists());
    }

    public function test_the_form_offers_only_departments_that_do_not_have_it_and_refuses_the_others(): void
    {
        $this->actingAs($this->fireOfficer)->get("/reports/{$this->incident->id}")
            ->assertOk()
            ->assertSee('Share with another department')
            ->assertSee('<option value="'.$this->department('LOCALGOV')->id.'"', false)
            ->assertSee('<option value="'.$this->department('DMC')->id.'"', false)
            ->assertDontSee('<option value="'.$this->department('POLICE')->id.'"', false);

        $this->from("/reports/{$this->incident->id}")->shareAs($this->fireOfficer, 'POLICE')
            ->assertRedirect("/reports/{$this->incident->id}")
            ->assertSessionHasErrors(['department_id' => 'That department already has this incident.'], null, 'share');

        $this->shareAs($this->fireOfficer, note: str_repeat('a', 501))
            ->assertSessionHasErrors(['share_note' => 'A note can be at most 500 characters.'], null, 'share');

        $this->actingAs($this->fireOfficer)->post("/reports/{$this->incident->id}/shares", [])
            ->assertSessionHasErrors(['department_id' => 'Choose the department to share it with.'], null, 'share');

        $this->assertSame(0, IncidentShare::count());

        // Once every department has it, there is nothing left to choose.
        foreach (['LOCALGOV', 'DMC'] as $code) {
            $this->incident->shareWith($this->department($code), $this->fireOfficer);
        }
        $this->actingAs($this->fireOfficer)->get("/reports/{$this->incident->id}")
            ->assertSee('Every department already has this incident.');
    }

    public function test_sharing_twice_or_after_closing_changes_nothing(): void
    {
        $localGov = $this->department('LOCALGOV');

        $this->assertNotNull($this->incident->shareWith($localGov, $this->fireOfficer));
        $this->assertNull($this->incident->shareWith($localGov, $this->fireOfficer)); // already there

        $this->incident->update(['status' => IncidentStatus::Closed]);
        $this->assertNull($this->incident->shareWith($this->department('DMC'), $this->fireOfficer));

        $this->assertSame(1, IncidentShare::count());
        $this->assertSame(1, ActivityLog::where('action', 'incident.shared')->count());
    }

    public function test_the_report_page_says_who_shared_it_and_why_but_not_to_the_reporter(): void
    {
        $this->incident->shareWith($this->department('LOCALGOV'), $this->fireOfficer, 'Shop owners need a shelter for tonight.');

        $this->actingAs($this->officerOf('POLICE'))->get("/reports/{$this->incident->id}")
            ->assertSee('Sent to Fire and Rescue Services, Hospitals and Ambulance Services and Police Department.')
            ->assertSee('Shared with Local Government Authorities by '.$this->fireOfficer->name.', Fire and Rescue Services')
            ->assertSee('Shop owners need a shelter for tonight.');

        // The reporter sees where it went, but not who asked or the internal note.
        $this->actingAs($this->incident->reporter)->get("/reports/{$this->incident->id}")
            ->assertOk()
            ->assertSee('Shared with Local Government Authorities')
            ->assertDontSee($this->fireOfficer->name)
            ->assertDontSee('Shop owners need a shelter for tonight.')
            ->assertDontSee('Share with another department');
    }

    public function test_sharing_is_live_for_the_new_departments_list_and_open_report_pages(): void
    {
        Event::fake([IncidentRouted::class, IncidentShared::class]);
        $localGov = $this->department('LOCALGOV');

        $this->incident->shareWith($localGov, $this->fireOfficer);

        Event::assertDispatched(IncidentRouted::class, function (IncidentRouted $event) use ($localGov) {
            $channels = collect($event->broadcastOn())->map->name->all();

            return $channels === ["private-departments.{$localGov->id}"];
        });
        Event::assertDispatched(IncidentShared::class, function (IncidentShared $event) use ($localGov) {
            return $event->broadcastAs() === 'incident.shared'
                && collect($event->broadcastOn())->map->name->all() === ["private-incidents.{$this->incident->id}"]
                && $event->broadcastWith() === ['id' => $this->incident->id, 'department' => $localGov->name];
        });

        // What an open report page fetches after hearing it: the new line, and the form without Local Government.
        $parts = $this->actingAs($this->fireOfficer)->getJson("/reports/{$this->incident->id}/live")->assertOk()->json();
        $this->assertStringContainsString('Shared with Local Government Authorities', $parts['progress']);
        $this->assertStringContainsString('Share with another department', $parts['share']);
        $this->assertStringNotContainsString('<option value="'.$localGov->id.'"', $parts['share']);

        // The reporter gets no share form.
        $this->assertSame('', $this->actingAs($this->incident->reporter)->getJson("/reports/{$this->incident->id}/live")->json('share'));
    }

    public function test_it_shows_on_the_alerts_page_and_opening_the_incident_marks_it_read(): void
    {
        $localGovOfficer = $this->officerOf('LOCALGOV');
        $this->shareAs($this->fireOfficer);

        $this->assertSame(1, $localGovOfficer->unreadNotifications()->where('type', 'shared')->count());

        $this->actingAs($localGovOfficer)->get('/alerts')
            ->assertOk()
            ->assertSee("Shared with your department: Fire report #{$this->incident->id}")
            ->assertSee('From '.$this->fireOfficer->name.', Fire and Rescue Services. Pettah market, Colombo')
            ->assertSee('Shop owners need a shelter for tonight.')
            ->assertSee('Open the incident');

        $this->actingAs($localGovOfficer)->get("/reports/{$this->incident->id}")->assertOk();
        $this->assertSame(0, $localGovOfficer->unreadNotifications()->where('type', 'shared')->count());
    }
}
