<?php

namespace Tests\Feature\Messages;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\Message;
use App\Models\ResponseTeam;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\ResponseTeamSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An incident's message thread (FR-60): who can read it, who can write in it, and what it shows. */
class IncidentThreadTest extends TestCase
{
    use RefreshDatabase;

    private User $fireOfficer;

    private Incident $incident;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class, ResponseTeamSeeder::class]);
        $this->fireOfficer = $this->officerOf('FIRE');

        // A verified fire, sent to Fire, Health and Police by the routing rules, with one fire crew sent.
        $this->incident = Incident::factory()->verified()->at(6.9147, 79.8520)->create([
            'disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id'),
        ]);
        $this->incident->routeToDepartments();
        $this->incident->dispatchTeams([$this->team('Fire Crew Colombo')->id], $this->fireOfficer);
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

    private function responderOf(string $teamName): User
    {
        return User::factory()->create(['role' => Role::Responder, 'response_team_id' => $this->team($teamName)->id]);
    }

    private function message(User $from, string $body, int $minutesAgo = 0): Message
    {
        return Message::forceCreate([
            'incident_id' => $this->incident->id, 'user_id' => $from->id, 'body' => $body,
            'created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now()->subMinutes($minutesAgo),
        ]);
    }

    private function write(User $as, string $body)
    {
        return $this->actingAs($as)->post("/reports/{$this->incident->id}/messages", ['body' => $body]);
    }

    public function test_the_people_working_on_an_incident_can_read_its_thread(): void
    {
        $this->message($this->fireOfficer, 'Crew on the way from Kotahena.');

        $readers = [
            User::factory()->create(['role' => Role::GovernmentOfficer]),
            User::factory()->create(['role' => Role::Admin]),
            $this->fireOfficer,
            $this->officerOf('HEALTH'), // the incident was sent to Health too
            $this->responderOf('Fire Crew Colombo'), // the team that was sent
        ];

        foreach ($readers as $reader) {
            $this->actingAs($reader)->get("/reports/{$this->incident->id}")
                ->assertOk()
                ->assertSee('id="messages"', false)
                ->assertSee('Crew on the way from Kotahena.');
        }
    }

    public function test_the_civilian_who_reported_it_and_other_departments_cannot_read_it(): void
    {
        $this->message($this->fireOfficer, 'Crew on the way from Kotahena.');

        // The reporter sees their report, but no internal messages.
        $this->actingAs($this->incident->reporter)->get("/reports/{$this->incident->id}")
            ->assertOk()
            ->assertDontSee('id="messages"', false)
            ->assertDontSee('Crew on the way');

        // An officer of a department it was not sent to is told why.
        $this->actingAs($this->officerOf('LOCALGOV'))->get("/reports/{$this->incident->id}")
            ->assertOk()
            ->assertDontSee('Crew on the way')
            ->assertSee('Only the departments this incident was sent to');

        // A responder whose team was not sent cannot open the report at all.
        $this->actingAs($this->responderOf('Fire Crew Dehiwala'))->get("/reports/{$this->incident->id}")->assertForbidden();
    }

    public function test_messages_show_the_sender_and_time_oldest_first(): void
    {
        $responder = $this->responderOf('Fire Crew Colombo');
        $later = $this->message($responder, 'On scene now.', 5);
        $earlier = $this->message($this->fireOfficer, 'Crew on the way.', 15); // saved second, but older

        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))
            ->get("/reports/{$this->incident->id}")
            ->assertSeeInOrder(['Crew on the way.', 'On scene now.'])
            ->assertSee($this->fireOfficer->name)
            ->assertSee('Fire and Rescue Services') // the officer's department
            ->assertSee('Fire Crew Colombo') // the responder's team
            ->assertSee($earlier->created_at->format('j M Y, g:i A'))
            ->assertSee($later->created_at->format('j M Y, g:i A'));

        // Your own messages say "You".
        $this->actingAs($responder)->get("/reports/{$this->incident->id}")
            ->assertSee('<strong>You</strong>', false);
    }

    public function test_a_message_lands_at_the_end_of_the_thread(): void
    {
        $this->message($this->fireOfficer, 'Crew on the way.', 10);
        $responder = $this->responderOf('Fire Crew Colombo');

        $this->write($responder, "  Fire is out.\nChecking the next shop.  ")
            ->assertRedirect("/reports/{$this->incident->id}#messages");

        $message = $this->incident->messages()->get()->last();
        $this->assertSame("Fire is out.\nChecking the next shop.", $message->body);
        $this->assertTrue($message->sender->is($responder));

        // Line breaks are kept, and the text is escaped.
        $this->write($responder, '<b>Not bold</b>');
        $this->actingAs($responder)->get("/reports/{$this->incident->id}")
            ->assertSee('Fire is out.<br />', false)
            ->assertSee('&lt;b&gt;Not bold&lt;/b&gt;', false);
    }

    public function test_only_the_people_working_on_it_can_write(): void
    {
        $this->write($this->incident->reporter, 'Any news?')->assertForbidden();
        $this->write($this->officerOf('LOCALGOV'), 'Can we help?')->assertForbidden();
        $this->write($this->responderOf('Fire Crew Dehiwala'), 'On our way?')->assertForbidden();
        $this->write(User::factory()->create(['role' => Role::Admin]), 'Noted.')->assertRedirect();

        $this->assertSame(['Noted.'], $this->incident->messages()->pluck('body')->all());
    }

    public function test_a_closed_incident_keeps_its_thread_but_takes_no_new_messages(): void
    {
        $this->message($this->fireOfficer, 'Fire is out.');
        $this->incident->update(['status' => IncidentStatus::Closed, 'closed_at' => now()]);

        $this->actingAs($this->fireOfficer)->get("/reports/{$this->incident->id}")
            ->assertSee('Fire is out.')
            ->assertDontSee('Send message')
            ->assertSee('so no new messages can be written');

        $this->write($this->fireOfficer, 'One more thing.')->assertForbidden();
        $this->assertSame(1, $this->incident->messages()->count());
    }

    public function test_an_empty_or_too_long_message_is_refused(): void
    {
        $this->write($this->fireOfficer, '   ')->assertSessionHasErrorsIn('message', ['body' => 'Write a message first.']);
        $this->write($this->fireOfficer, str_repeat('a', 2001))
            ->assertSessionHasErrorsIn('message', ['body' => 'A message can be at most 2,000 characters.']);

        $this->assertSame(0, $this->incident->messages()->count());
    }
}
