<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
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

/** Admins managing departments, response teams and routing rules (FR-31, FR-33). */
class DepartmentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class, ResponseTeamSeeder::class]);
        $this->admin = User::factory()->create(['role' => Role::Admin]);
    }

    private function department(string $code): Department
    {
        return Department::where('code', $code)->firstOrFail();
    }

    private function type(string $slug): DisasterType
    {
        return DisasterType::where('slug', $slug)->firstOrFail();
    }

    /** The routing grid as it is saved now, as the form would send it unchanged. */
    private function currentRules(): array
    {
        return DisasterType::with('departments')->get()
            ->mapWithKeys(fn (DisasterType $type) => [$type->id => $type->departments->modelKeys()])
            ->all();
    }

    public function test_only_admins_can_open_the_pages(): void
    {
        foreach ([Role::Civilian, Role::Responder, Role::DepartmentOfficer, Role::GovernmentOfficer] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/admin/departments')->assertForbidden();
            $this->actingAs($user)->get('/admin/routing')->assertForbidden();
            $this->actingAs($user)->put('/admin/routing', ['rules' => []])->assertForbidden();
        }

        $this->actingAs($this->admin)->get('/admin/departments')->assertOk()
            ->assertSee('Fire and Rescue Services')
            ->assertSee('3 of 3'); // Fire's teams available
        $this->actingAs($this->admin)->get('/admin/routing')->assertOk();
    }

    public function test_an_admin_can_add_a_department(): void
    {
        $this->actingAs($this->admin)->post('/admin/departments', [
            'name' => 'Sri Lanka Navy Rescue', 'code' => ' navy ', 'phone' => '0112445368', 'email' => 'rescue@navy.test',
        ])->assertSessionHasNoErrors();

        $navy = Department::where('code', 'NAVY')->firstOrFail(); // trimmed and in capitals
        $this->assertSame('Sri Lanka Navy Rescue', $navy->name);
        $this->assertDatabaseHas('activity_logs', ['action' => 'department.created', 'subject_id' => $navy->id]);

        // Names and codes are unique, and codes are short capitals.
        $this->actingAs($this->admin)->post('/admin/departments', ['name' => 'Police Department', 'code' => 'POLICE'])
            ->assertSessionHasErrors([
                'name' => 'There is already a department with this name.',
                'code' => 'Another department already uses this code.',
            ]);
        $this->actingAs($this->admin)->post('/admin/departments', ['name' => 'Coast Guard', 'code' => 'coast guard!'])
            ->assertSessionHasErrors(['code' => 'Use 2 to 20 capital letters, digits or _, for example FIRE.']);
    }

    public function test_a_departments_code_never_changes(): void
    {
        $dmc = $this->department('DMC');

        $this->actingAs($this->admin)->put("/admin/departments/{$dmc->id}", [
            'name' => 'Disaster Management Centre (DMC)', 'code' => 'CHANGED', 'phone' => '117',
        ])->assertSessionHasNoErrors();

        $dmc->refresh();
        $this->assertSame('Disaster Management Centre (DMC)', $dmc->name);
        $this->assertSame('117', $dmc->phone);
        $this->assertSame('DMC', $dmc->code); // config/dmeas.php finds the fallback department by it
    }

    public function test_an_admin_can_add_a_team(): void
    {
        $fire = $this->department('FIRE');

        $this->actingAs($this->admin)->post("/admin/departments/{$fire->id}/teams", [
            'name' => 'Fire Crew Galle', 'latitude' => 6.0535, 'longitude' => 80.2210,
        ])->assertSessionHas('status', 'Fire Crew Galle added. It is available to send now.');

        $team = ResponseTeam::where('name', 'Fire Crew Galle')->firstOrFail();
        $this->assertSame($fire->id, $team->department_id);
        $this->assertTrue($team->isAvailable());
        $this->assertNull($team->location_updated_at); // a base location, not a live one

        // The same name twice in one department is refused (in the add form's own error bag),
        // but another department may use it.
        $this->actingAs($this->admin)->post("/admin/departments/{$fire->id}/teams", ['name' => 'Fire Crew Galle'])
            ->assertSessionHasErrorsIn('newTeam', ['name' => 'This department already has a team with this name.']);
        $police = $this->department('POLICE');
        $this->actingAs($this->admin)->post("/admin/departments/{$police->id}/teams", ['name' => 'Fire Crew Galle'])
            ->assertSessionHasNoErrors();

        // Location: both numbers or neither, inside Sri Lanka.
        $this->actingAs($this->admin)->post("/admin/departments/{$fire->id}/teams", ['name' => 'Fire Crew Matara', 'latitude' => 5.95])
            ->assertSessionHasErrorsIn('newTeam', ['longitude']);
    }

    public function test_an_admin_can_rename_a_team(): void
    {
        $team = ResponseTeam::where('name', 'Fire Crew Kandy')->firstOrFail();

        $this->actingAs($this->admin)->put("/admin/teams/{$team->id}", ['name' => 'Fire Crew Kandy City'])
            ->assertRedirect("/admin/departments/{$team->department_id}/edit");

        $this->assertSame('Fire Crew Kandy City', $team->fresh()->name);
        $this->assertDatabaseHas('activity_logs', ['action' => 'team.renamed', 'description' => 'Renamed team Fire Crew Kandy to Fire Crew Kandy City']);

        $this->actingAs($this->admin)->put("/admin/teams/{$team->id}", ['name' => 'Fire Crew Colombo'])
            ->assertSessionHasErrorsIn("team{$team->id}", ['name']);
    }

    public function test_only_a_team_that_was_never_used_can_be_removed(): void
    {
        $unused = ResponseTeam::where('name', 'Fire Crew Kandy')->firstOrFail();
        $this->actingAs($this->admin)->delete("/admin/teams/{$unused->id}")
            ->assertSessionHas('status', 'Fire Crew Kandy removed.');
        $this->assertModelMissing($unused);

        // Sent to an incident once: part of the history, so it stays.
        $sent = ResponseTeam::where('name', 'Fire Crew Dehiwala')->firstOrFail();
        $incident = Incident::factory()->create();
        $incident->dispatches()->create(['response_team_id' => $sent->id, 'dispatched_at' => now(), 'completed_at' => now()]);
        $this->actingAs($this->admin)->delete("/admin/teams/{$sent->id}")
            ->assertSessionHas('error', 'Fire Crew Dehiwala can\'t be removed. It has been sent to incidents, and that history is kept.');
        $this->assertModelExists($sent);

        // Has a responder: move them first.
        $staffed = ResponseTeam::where('name', 'Fire Crew Colombo')->firstOrFail();
        User::factory()->create(['role' => Role::Responder, 'response_team_id' => $staffed->id]);
        $this->actingAs($this->admin)->delete("/admin/teams/{$staffed->id}")->assertSessionHas('error');
        $this->assertModelExists($staffed);
    }

    public function test_an_admin_can_change_the_routing_rules(): void
    {
        $fire = $this->type('fire');
        $rules = $this->currentRules();
        // Fire: add the Disaster Management Centre, stop sending it to the Police.
        $rules[$fire->id] = [$this->department('FIRE')->id, $this->department('HEALTH')->id, $this->department('DMC')->id];

        $this->actingAs($this->admin)->put('/admin/routing', ['rules' => $rules])
            ->assertSessionHas('status', 'Routing saved: 1 disaster type changed. The change applies to incidents verified from now on.');

        $this->assertSame(['DMC', 'FIRE', 'HEALTH'], $fire->departments()->orderBy('code')->pluck('code')->all());
        $this->assertDatabaseHas('activity_logs', ['action' => 'routing.updated', 'description' => 'Changed routing. Fire: added DMC, removed POLICE']);

        // Saving again without changes says so.
        $this->actingAs($this->admin)->put('/admin/routing', ['rules' => $rules])->assertSessionHas('status', 'Nothing changed.');
    }

    public function test_new_rules_apply_to_newly_verified_incidents_only(): void
    {
        $fire = $this->type('fire');
        $earlier = Incident::factory()->verified()->create(['disaster_type_id' => $fire->id]);
        $earlier->routeToDepartments(); // Fire, Health, Police

        $rules = $this->currentRules();
        $rules[$fire->id] = [$this->department('FIRE')->id];
        $this->actingAs($this->admin)->put('/admin/routing', ['rules' => $rules]);

        $later = Incident::factory()->verified()->create(['disaster_type_id' => $fire->id]);
        $later->routeToDepartments();

        $this->assertSame(['FIRE'], $later->departments()->pluck('code')->all());
        $this->assertSame(['FIRE', 'HEALTH', 'POLICE'], $earlier->departments()->orderBy('code')->pluck('code')->all());
    }

    public function test_every_disaster_type_needs_at_least_one_department(): void
    {
        $storm = $this->type('storm');
        $rules = $this->currentRules();
        unset($rules[$storm->id]); // nothing ticked on the Storm row
        $rules[$this->type('fire')->id] = [$this->department('FIRE')->id]; // a valid change on another row

        $this->actingAs($this->admin)->put('/admin/routing', ['rules' => $rules])
            ->assertSessionHasErrors(["rules.{$storm->id}" => 'Tick at least one department for Storm.']);

        // Nothing at all was saved, not even the valid Fire change.
        $this->assertSame(3, $storm->departments()->count());
        $this->assertSame(3, $this->type('fire')->departments()->count());

        // Departments that don't exist are refused too.
        $rules = $this->currentRules();
        $rules[$storm->id] = [99999];
        $this->actingAs($this->admin)->put('/admin/routing', ['rules' => $rules])->assertSessionHasErrors("rules.{$storm->id}.0");
    }

    public function test_the_routing_page_warns_about_a_department_that_receives_nothing(): void
    {
        $this->actingAs($this->admin)->get('/admin/routing')->assertDontSee('receives no disaster types');

        Department::create(['name' => 'Sri Lanka Navy Rescue', 'code' => 'NAVY']);

        $this->actingAs($this->admin)->get('/admin/routing')
            ->assertSee('Sri Lanka Navy Rescue receives no disaster types, so its officers get no new incidents.');
    }
}
