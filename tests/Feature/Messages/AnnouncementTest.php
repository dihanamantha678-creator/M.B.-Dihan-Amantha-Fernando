<?php

namespace Tests\Feature\Messages;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\ResponseTeam;
use App\Models\User;
use App\Notifications\AnnouncementPosted;
use App\Notifications\Channels\SimulatedSmsChannel;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\ResponseTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Announcements to all departments or to one (FR-61), highlighted until opened (FR-62). */
class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private User $gov;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, ResponseTeamSeeder::class]);
        $this->gov = User::factory()->create(['role' => Role::GovernmentOfficer]);
    }

    private function department(string $code): Department
    {
        return Department::where('code', $code)->firstOrFail();
    }

    private function officerOf(string $code, array $attributes = []): User
    {
        return User::factory()->create(['role' => Role::DepartmentOfficer, 'department_id' => $this->department($code)->id, ...$attributes]);
    }

    private function responderOf(string $teamName): User
    {
        return User::factory()->create(['role' => Role::Responder, 'response_team_id' => ResponseTeam::where('name', $teamName)->value('response_team_id')]);
    }

    private function send(User $as, string $to, string $title = 'Heavy rain warning', string $body = 'Keep teams on standby for 48 hours.')
    {
        return $this->actingAs($as)->post('/announcements', ['to' => $to, 'title' => $title, 'body' => $body]);
    }

    private function announcement(?string $code, string $title, int $hoursAgo = 1): Announcement
    {
        return Announcement::forceCreate([
            'user_id' => $this->gov->id, 'department_id' => $code ? $this->department($code)->id : null,
            'title' => $title, 'body' => "{$title}: details.",
            'created_at' => now()->subHours($hoursAgo), 'updated_at' => now()->subHours($hoursAgo),
        ]);
    }

    public function test_only_government_officers_and_admins_can_send_announcements(): void
    {
        foreach ([$this->gov, User::factory()->create(['role' => Role::Admin])] as $sender) {
            $this->actingAs($sender)->get('/announcements/new')->assertOk()->assertSee('Send announcement');
        }

        foreach ([$this->officerOf('FIRE'), $this->responderOf('Fire Crew Colombo'), User::factory()->create()] as $other) {
            $this->actingAs($other)->get('/announcements/new')->assertForbidden();
            $this->send($other, 'all')->assertForbidden();
        }

        $this->assertSame(0, Announcement::count());
    }

    public function test_an_announcement_to_all_departments_reaches_everyone_who_responds(): void
    {
        Notification::fake();
        $fire = $this->officerOf('FIRE');
        $police = $this->officerOf('POLICE');
        $crew = $this->responderOf('Fire Crew Colombo');
        $otherGov = User::factory()->create(['role' => Role::GovernmentOfficer]);
        $admin = User::factory()->create(['role' => Role::Admin]);
        $civilian = User::factory()->create();
        $switchedOff = $this->officerOf('DMC', ['is_active' => false]);

        $this->send($this->gov, 'all')
            ->assertRedirect()
            ->assertSessionHas('status', 'Announcement sent to 5 people.');

        $announcement = Announcement::sole();
        $this->assertNull($announcement->department_id);
        foreach ([$fire, $police, $crew, $otherGov, $admin] as $person) {
            Notification::assertSentTo($person, AnnouncementPosted::class);
        }
        foreach ([$this->gov, $civilian, $switchedOff] as $person) {
            Notification::assertNotSentTo($person, AnnouncementPosted::class);
        }
        $this->assertTrue(ActivityLog::where('action', 'announcement.sent')->where('description', 'like', '%All departments%')->exists());
    }

    public function test_an_announcement_to_one_department_reaches_only_that_department(): void
    {
        Notification::fake();
        $fire = $this->officerOf('FIRE');
        $crew = $this->responderOf('Fire Crew Colombo'); // a Fire and Rescue team
        $police = $this->officerOf('POLICE');
        $policeUnit = $this->responderOf('Police Unit Colombo Central');
        $otherGov = User::factory()->create(['role' => Role::GovernmentOfficer]);

        $this->send($this->gov, (string) $this->department('FIRE')->id, 'Ladder truck check')
            ->assertSessionHas('status', 'Announcement sent to 2 people.');

        Notification::assertSentTo([$fire, $crew], AnnouncementPosted::class);
        Notification::assertNotSentTo([$police, $policeUnit, $otherGov], AnnouncementPosted::class);
    }

    public function test_only_the_chosen_department_can_see_it(): void
    {
        $this->announcement(null, 'Heavy rain warning');
        $fireOnly = $this->announcement('FIRE', 'Ladder truck check');

        $this->actingAs($this->officerOf('POLICE'))->get('/announcements')
            ->assertOk()->assertSee('Heavy rain warning')->assertDontSee('Ladder truck check');
        $this->actingAs($this->officerOf('POLICE'))->get("/announcements/{$fireOnly->id}")->assertForbidden();
        $this->actingAs($this->responderOf('Police Unit Colombo Central'))->get("/announcements/{$fireOnly->id}")->assertForbidden();

        foreach ([$this->officerOf('FIRE'), $this->responderOf('Fire Crew Colombo'), User::factory()->create(['role' => Role::Admin])] as $reader) {
            $this->actingAs($reader)->get('/announcements')->assertSee('Heavy rain warning')->assertSee('Ladder truck check');
            $this->actingAs($reader)->get("/announcements/{$fireOnly->id}")->assertOk()->assertSee('Ladder truck check: details.');
        }

        // Civilians get alerts, not announcements.
        $this->actingAs(User::factory()->create())->get('/announcements')->assertForbidden();
    }

    public function test_new_announcements_stay_highlighted_until_opened(): void
    {
        $older = $this->announcement(null, 'Heavy rain warning', 8);
        $this->announcement('FIRE', 'Ladder truck check', 2);
        $fire = $this->officerOf('FIRE');

        $this->actingAs($fire)->get('/announcements')
            ->assertSee('2 new announcements.')
            ->assertSeeInOrder(['Ladder truck check', 'Heavy rain warning']); // newest first
        $this->actingAs($fire)->get('/dashboard')->assertSee('2 new');

        $this->actingAs($fire)->get("/announcements/{$older->id}")->assertOk();
        $this->actingAs($fire)->get("/announcements/{$older->id}")->assertOk(); // opening twice keeps the first time

        $this->assertSame(1, $older->readers()->count());
        $this->actingAs($fire)->get('/announcements')->assertSee('1 new announcement.');
        $this->actingAs($fire)->get('/dashboard')->assertSee('1 new');

        // Still new for everyone else.
        $this->actingAs($this->officerOf('FIRE'))->get('/announcements')->assertSee('2 new announcements.');
    }

    public function test_the_sender_has_already_read_their_own_announcement(): void
    {
        $this->send($this->gov, 'all');

        $this->actingAs($this->gov)->get('/announcements')->assertSee('You have opened all of them.');
    }

    public function test_opening_an_announcement_marks_its_notification_read(): void
    {
        $fire = $this->officerOf('FIRE');
        $this->send($this->gov, 'all');
        $announcement = Announcement::sole();
        $this->assertSame(1, $fire->unreadNotifications()->where('type', 'announcement')->count());

        $this->actingAs($fire)->get("/announcements/{$announcement->id}");

        $this->assertSame(0, $fire->unreadNotifications()->count());
    }

    public function test_a_bad_announcement_is_refused(): void
    {
        $this->send($this->gov, '9999')->assertSessionHasErrors(['to' => 'Choose all departments or one of the departments in the list.']);
        $this->send($this->gov, 'all', '', '')->assertSessionHasErrors([
            'title' => 'Give the announcement a title.',
            'body' => 'Write the announcement.',
        ]);
        $this->send($this->gov, 'all', str_repeat('a', 121), str_repeat('b', 2001))->assertSessionHasErrors([
            'title' => 'A title can be at most 120 characters.',
            'body' => 'An announcement can be at most 2,000 characters.',
        ]);

        $this->assertSame(0, Announcement::count());
    }

    public function test_an_announcement_travels_by_every_route_text_message_included(): void
    {
        $announcement = $this->announcement('FIRE', 'Ladder truck check');
        $officer = $this->officerOf('FIRE', ['phone' => '0771234567']);
        $notification = new AnnouncementPosted($announcement);

        $this->assertContains(SimulatedSmsChannel::class, $notification->via($officer));
        $this->assertContains('mail', $notification->via($officer));

        $mail = $notification->toMail($officer);
        $this->assertSame('DMEAS announcement: Ladder truck check', $mail->subject);
        $this->assertStringContainsString('sent an announcement to the Fire and Rescue Services', $mail->introLines[0]);
        $this->assertStringEndsWith("/announcements/{$announcement->id}", $mail->actionUrl);

        $sms = $notification->toSms($officer);
        $this->assertStringStartsWith('DMEAS ANNOUNCEMENT: Ladder truck check.', $sms);
        $this->assertLessThanOrEqual(160, mb_strlen($sms));
    }

    public function test_the_alerts_page_lists_an_announcement_with_a_link(): void
    {
        $fire = $this->officerOf('FIRE');
        $this->send($this->gov, (string) $this->department('FIRE')->id, 'Ladder truck check');
        $announcement = Announcement::sole();

        $this->actingAs($fire)->get('/alerts')
            ->assertSee('Ladder truck check')
            ->assertSee("From {$this->gov->name}, Government Officer, to Fire and Rescue Services.")
            ->assertSee("/announcements/{$announcement->id}", false)
            ->assertSee('Open the announcement');
    }

    public function test_every_staff_dashboard_and_menu_has_announcements_but_civilians_do_not(): void
    {
        $this->announcement(null, 'Heavy rain warning');

        foreach ([
            $this->officerOf('FIRE'),
            $this->responderOf('Fire Crew Colombo'),
            User::factory()->create(['role' => Role::Responder]), // not in a team yet
            $this->gov,
            User::factory()->create(['role' => Role::Admin]),
        ] as $staff) {
            $this->actingAs($staff)->get('/dashboard')
                ->assertOk()
                ->assertSee('data-live-part="announcements"', false)
                ->assertSee('Heavy rain warning')
                ->assertSee('href="'.route('announcements.index').'"', false);
        }

        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Heavy rain warning')
            ->assertDontSee(route('announcements.index'));
    }
}
