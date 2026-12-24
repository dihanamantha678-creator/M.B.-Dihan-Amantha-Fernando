<?php

namespace Tests\Feature\Messages;

use App\Enums\Role;
use App\Events\MessagePosted;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Dispatch;
use App\Models\Incident;
use App\Models\Message;
use App\Models\ResponseTeam;
use App\Models\User;
use App\Notifications\Channels\SimulatedSmsChannel;
use App\Notifications\IncidentMessagePosted;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\ResponseTeamSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** New thread messages arrive live (FR-63) and reach the people working on the incident. */
class LiveThreadTest extends TestCase
{
    use RefreshDatabase;

    private User $fireOfficer;

    private Incident $incident;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class, ResponseTeamSeeder::class]);
        $this->fireOfficer = $this->officerOf('FIRE');

        // A verified fire, sent to Fire, Health and Police, with a fire crew working there.
        $this->incident = Incident::factory()->verified()->at(6.9147, 79.8520)->create([
            'disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id'),
        ]);
        $this->incident->routeToDepartments();
        $this->incident->dispatchTeams([$this->team('Fire Crew Colombo')->id], $this->fireOfficer);
    }

    private function officerOf(string $code, array $attributes = []): User
    {
        return User::factory()->create([
            'role' => Role::DepartmentOfficer,
            'department_id' => Department::where('code', $code)->value('department_id'),
            ...$attributes,
        ]);
    }

    private function team(string $name): ResponseTeam
    {
        return ResponseTeam::where('name', $name)->firstOrFail();
    }

    private function responderOf(string $teamName): User
    {
        return User::factory()->create(['role' => Role::Responder, 'response_team_id' => $this->team($teamName)->id]);
    }

    private function write(User $as, string $body)
    {
        return $this->actingAs($as)->post("/reports/{$this->incident->id}/messages", ['body' => $body]);
    }

    public function test_a_new_message_goes_live_on_the_threads_own_channel_with_only_its_id(): void
    {
        Event::fake([MessagePosted::class]);

        $this->write($this->fireOfficer, 'Crew on the way.');

        $message = Message::sole();
        Event::assertDispatched(MessagePosted::class, function (MessagePosted $event) use ($message) {
            return $event->broadcastOn()[0]->name === "private-incidents.{$this->incident->id}.thread"
                && $event->broadcastAs() === 'message.posted'
                && $event->broadcastWith() === ['id' => $message->id];
        });
    }

    public function test_the_open_page_fetches_the_thread_with_its_own_login(): void
    {
        Message::forceCreate(['incident_id' => $this->incident->id, 'user_id' => $this->fireOfficer->id, 'body' => 'Crew on the way.']);

        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))
            ->getJson("/reports/{$this->incident->id}/live")
            ->assertOk()
            ->assertJsonPath('messages', fn (string $html) => str_contains($html, 'Crew on the way.') && str_contains($html, 'data-thread'));

        // The reporter's page gets nothing: the thread is internal.
        $this->actingAs($this->incident->reporter)
            ->getJson("/reports/{$this->incident->id}/live")
            ->assertOk()
            ->assertJsonPath('messages', '');
    }

    public function test_the_people_working_on_it_hear_about_a_message_but_not_the_sender(): void
    {
        Notification::fake();

        $health = $this->officerOf('HEALTH');
        $police = $this->officerOf('POLICE');
        $crew = $this->responderOf('Fire Crew Colombo');
        $joinedIn = User::factory()->create(['role' => Role::GovernmentOfficer]);
        Message::forceCreate(['incident_id' => $this->incident->id, 'user_id' => $joinedIn->id, 'body' => 'Keep the road clear.']);

        // Not working on it now: another department, a government officer who never wrote,
        // a team that has finished, a switched-off account, and the reporter.
        $localGov = $this->officerOf('LOCALGOV');
        $otherGov = User::factory()->create(['role' => Role::GovernmentOfficer]);
        $this->incident->dispatchTeams([$this->team('Ambulance Colombo 1')->id], $health);
        Dispatch::where('response_team_id', $this->team('Ambulance Colombo 1')->id)->update(['completed_at' => now()]);
        $finished = $this->responderOf('Ambulance Colombo 1');
        $switchedOff = $this->officerOf('HEALTH', ['is_active' => false]);

        $this->write($this->fireOfficer, 'Crew on the way.');

        foreach ([$health, $police, $crew, $joinedIn] as $person) {
            Notification::assertSentTo($person, IncidentMessagePosted::class);
        }
        foreach ([$this->fireOfficer, $localGov, $otherGov, $finished, $switchedOff, $this->incident->reporter] as $person) {
            Notification::assertNotSentTo($person, IncidentMessagePosted::class);
        }
    }

    public function test_a_message_goes_by_every_route_except_a_text_message(): void
    {
        $message = Message::forceCreate(['incident_id' => $this->incident->id, 'user_id' => $this->fireOfficer->id, 'body' => 'Crew on the way.']);
        $officer = $this->officerOf('HEALTH', ['phone' => '0771234567']);

        $via = (new IncidentMessagePosted($message))->via($officer);

        $this->assertContains('database', $via);
        $this->assertContains('broadcast', $via);
        $this->assertContains('mail', $via);
        $this->assertNotContains(SimulatedSmsChannel::class, $via);
    }

    public function test_the_inbox_email_and_push_name_the_sender_and_open_the_thread(): void
    {
        $message = Message::forceCreate(['incident_id' => $this->incident->id, 'user_id' => $this->fireOfficer->id, 'body' => "Crew on the way.\nETA 10 minutes."]);
        $reader = $this->officerOf('HEALTH');
        $notification = new IncidentMessagePosted($message);
        $thread = "/reports/{$this->incident->id}#messages";

        $data = $notification->toArray($reader);
        $this->assertSame("New message: Fire report #{$this->incident->id}", $data['title']);
        $this->assertSame($this->fireOfficer->name, $data['sender']);
        $this->assertSame('Fire and Rescue Services', $data['sender_work']);
        $this->assertSame('Crew on the way. ETA 10 minutes.', $data['message']);

        $mail = $notification->toMail($reader);
        $this->assertSame("DMEAS New message: Fire report #{$this->incident->id}", $mail->subject);
        $this->assertStringEndsWith($thread, $mail->actionUrl);
        $this->assertSame(['Crew on the way.', 'ETA 10 minutes.'], array_slice($mail->introLines, 1));

        $push = $notification->toWebPush($reader, $notification)->toArray();
        $this->assertStringEndsWith($thread, $push['data']['url']);
        $this->assertSame("{$this->fireOfficer->name}: Crew on the way. ETA 10 minutes.", $push['body']);
    }

    public function test_the_alerts_page_lists_a_message_with_a_link_to_the_thread(): void
    {
        $health = $this->officerOf('HEALTH');

        $this->write($this->fireOfficer, 'Crew on the way.');

        $this->actingAs($health)->get('/alerts')
            ->assertOk()
            ->assertSee("New message: Fire report #{$this->incident->id}")
            ->assertSee($this->fireOfficer->name.', Fire and Rescue Services.')
            ->assertSee('Crew on the way.')
            ->assertSee("/reports/{$this->incident->id}#messages", false)
            ->assertSee('Open the thread');
    }

    public function test_opening_the_thread_marks_its_messages_as_read(): void
    {
        $health = $this->officerOf('HEALTH');
        $other = Incident::factory()->verified()->create();
        $note = fn (string $type, int $incidentId) => $health->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => $type, 'data' => ['incident_id' => $incidentId],
        ]);
        $thisThread = $note('message', $this->incident->id);
        $otherThread = $note('message', $other->id);
        $stageUpdate = $note('update', $this->incident->id);

        $this->actingAs($health)->get("/reports/{$this->incident->id}")->assertOk();

        $this->assertNotNull($thisThread->fresh()->read_at);
        $this->assertNull($otherThread->fresh()->read_at);
        $this->assertNull($stageUpdate->fresh()->read_at);
    }
}
