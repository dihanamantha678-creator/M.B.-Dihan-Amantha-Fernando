<?php

namespace Tests\Feature\Live;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Who may listen to which private channel (routes/channels.php, NFR-04, NFR-07). */
class ChannelAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tests normally use the "null" broadcaster, which lets everyone in. Switch to Reverb
        // with test keys, so /broadcasting/auth runs the real channel rules. Checking a channel
        // only signs a reply with the secret: it never contacts the Reverb server.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        require base_path('routes/channels.php');
    }

    /** What Echo sends before listening to a private channel. */
    private function askToListen(string $channel): TestResponse
    {
        return $this->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-{$channel}"]);
    }

    public function test_the_reporter_and_officers_can_listen_to_a_report(): void
    {
        $report = Incident::factory()->create();

        $this->actingAs($report->reporter)->askToListen("incidents.{$report->id}")
            ->assertOk()
            ->assertJsonStructure(['auth']);

        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer]))
            ->askToListen("incidents.{$report->id}")->assertOk();
    }

    public function test_only_the_people_working_on_a_report_can_listen_to_its_thread(): void
    {
        $fire = Department::create(['name' => 'Fire and Rescue Services', 'code' => 'FIRE']);
        $police = Department::create(['name' => 'Police Department', 'code' => 'POLICE']);
        $report = Incident::factory()->verified()->create();
        $report->departments()->attach($fire);
        $thread = "incidents.{$report->id}.thread";

        foreach ([
            User::factory()->create(['role' => Role::DepartmentOfficer, 'department_id' => $fire->id]),
            User::factory()->create(['role' => Role::GovernmentOfficer]),
            User::factory()->create(['role' => Role::Admin]),
        ] as $reader) {
            $this->actingAs($reader)->askToListen($thread)->assertOk();
        }

        // The reporter may listen to the report, but not to the internal thread.
        $this->actingAs($report->reporter)->askToListen("incidents.{$report->id}")->assertOk();
        $this->actingAs($report->reporter)->askToListen($thread)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer, 'department_id' => $police->id]))
            ->askToListen($thread)->assertForbidden();
    }

    public function test_other_civilians_cannot_listen_to_someone_elses_report(): void
    {
        $report = Incident::factory()->create();

        $this->actingAs(User::factory()->create())->askToListen("incidents.{$report->id}")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::Responder]))->askToListen("incidents.{$report->id}")->assertForbidden();
    }

    public function test_only_government_officers_can_listen_to_the_queue(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))->askToListen('verification')->assertOk();

        foreach ([Role::Civilian, Role::Responder, Role::DepartmentOfficer, Role::Admin] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->askToListen('verification')->assertForbidden();
        }
    }

    public function test_only_a_departments_own_officers_can_listen_to_it(): void
    {
        $fire = Department::create(['name' => 'Fire and Rescue Services', 'code' => 'FIRE']);
        $police = Department::create(['name' => 'Police Department', 'code' => 'POLICE']);

        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer, 'department_id' => $fire->id]))
            ->askToListen("departments.{$fire->id}")->assertOk();
        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer, 'department_id' => $police->id]))
            ->askToListen("departments.{$fire->id}")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::Responder, 'department_id' => $fire->id]))
            ->askToListen("departments.{$fire->id}")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))
            ->askToListen("departments.{$fire->id}")->assertForbidden();
    }

    public function test_only_a_teams_responders_and_its_department_can_listen_to_it(): void
    {
        $fire = Department::create(['name' => 'Fire and Rescue Services', 'code' => 'FIRE']);
        $police = Department::create(['name' => 'Police Department', 'code' => 'POLICE']);
        $crew = ResponseTeam::create(['department_id' => $fire->id, 'name' => 'Fire Crew Colombo']);
        $otherCrew = ResponseTeam::create(['department_id' => $fire->id, 'name' => 'Fire Crew Kandy']);

        $this->actingAs(User::factory()->create(['role' => Role::Responder, 'response_team_id' => $crew->id]))
            ->askToListen("teams.{$crew->id}")->assertOk();
        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer, 'department_id' => $fire->id]))
            ->askToListen("teams.{$crew->id}")->assertOk();

        $this->actingAs(User::factory()->create(['role' => Role::Responder, 'response_team_id' => $otherCrew->id]))
            ->askToListen("teams.{$crew->id}")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer, 'department_id' => $police->id]))
            ->askToListen("teams.{$crew->id}")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))
            ->askToListen("teams.{$crew->id}")->assertForbidden();
    }

    public function test_users_can_listen_only_to_their_own_channel(): void
    {
        $me = User::factory()->create();
        $someoneElse = User::factory()->create();

        $this->actingAs($me)->askToListen("App.Models.User.{$me->id}")->assertOk();
        $this->actingAs($me)->askToListen("App.Models.User.{$someoneElse->id}")->assertForbidden();
    }

    public function test_guests_cannot_listen_to_anything(): void
    {
        $report = Incident::factory()->create();

        $this->askToListen("incidents.{$report->id}")->assertForbidden();
        $this->askToListen('verification')->assertForbidden();
        $this->askToListen('map')->assertForbidden();
        $this->askToListen('map.teams')->assertForbidden();
    }

    public function test_everyone_logged_in_can_listen_to_the_map(): void
    {
        foreach (Role::cases() as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->askToListen('map')->assertOk();
        }
    }

    public function test_only_people_who_see_teams_can_listen_to_team_moves(): void
    {
        foreach ([Role::GovernmentOfficer, Role::DepartmentOfficer, Role::Admin, Role::Responder] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->askToListen('map.teams')->assertOk();
        }

        $this->actingAs(User::factory()->create())->askToListen('map.teams')->assertForbidden();
    }
}
