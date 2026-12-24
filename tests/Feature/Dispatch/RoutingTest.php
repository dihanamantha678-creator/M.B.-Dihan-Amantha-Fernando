<?php

namespace Tests\Feature\Dispatch;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Events\IncidentRouted;
use App\Events\IncidentStatusChanged;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Routing verified incidents to departments (FR-31, FR-32) and the department's incident list (FR-34). */
class RoutingTest extends TestCase
{
    use RefreshDatabase;

    private User $govOfficer;

    protected function setUp(): void
    {
        parent::setUp();

        // The real departments, disaster types and routing rules from the seeders.
        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class]);
        $this->govOfficer = User::factory()->create(['role' => Role::GovernmentOfficer]);
    }

    private function type(string $slug): int
    {
        return DisasterType::where('slug', $slug)->value('disaster_type_id');
    }

    private function officerOf(string $code): User
    {
        return User::factory()->create([
            'role' => Role::DepartmentOfficer,
            'department_id' => Department::where('code', $code)->value('department_id'),
        ]);
    }

    /** The department codes an incident was sent to, A to Z. */
    private function sentTo(Incident $incident): array
    {
        return $incident->departments()->orderBy('code')->pluck('code')->all();
    }

    public function test_verifying_a_report_sends_it_to_the_departments_its_rules_name(): void
    {
        $fire = Incident::factory()->create(['disaster_type_id' => $this->type('fire')]);

        $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/verify")
            ->assertSessionHas('status', "Report #{$fire->id} verified and sent to Fire and Rescue Services, Hospitals and Ambulance Services and Police Department.");

        $this->assertSame(['FIRE', 'HEALTH', 'POLICE'], $this->sentTo($fire));
        $this->assertDatabaseHas('activity_logs', ['action' => 'incident.routed', 'subject_id' => $fire->id]);
    }

    public function test_every_disaster_type_reaches_at_least_two_of_the_five_authorities(): void
    {
        // FR-32: the rules cover Police, Fire and Rescue, DMC, Hospitals and Local Government.
        $this->assertSame(['DMC', 'FIRE', 'HEALTH', 'LOCALGOV', 'POLICE'],
            Department::has('disasterTypes')->orderBy('code')->pluck('code')->all());

        foreach (DisasterType::withCount('departments')->get() as $type) {
            $this->assertGreaterThanOrEqual(2, $type->departments_count, "{$type->name} has too few departments");
        }
    }

    public function test_an_officer_report_is_sent_to_departments_at_once(): void
    {
        $this->actingAs($this->officerOf('POLICE'))->post('/reports', [
            'disaster_type_id' => $this->type('road-emergency'), 'severity' => 4,
            'description' => 'Bus and lorry collision, people trapped.', 'district' => 'Colombo',
            'latitude' => 6.9147, 'longitude' => 79.8520, 'location_note' => 'Galle Road',
        ]);

        $this->assertSame(['HEALTH', 'POLICE'], $this->sentTo(Incident::firstOrFail()));
    }

    public function test_a_type_with_no_rules_goes_to_the_disaster_management_centre(): void
    {
        $tsunami = DisasterType::create(['name' => 'Tsunami', 'slug' => 'tsunami', 'alert_radius_km' => 20]);
        $report = Incident::factory()->create(['disaster_type_id' => $tsunami->id]);

        $this->actingAs($this->govOfficer)->post("/reports/{$report->id}/verify");

        $this->assertSame(['DMC'], $this->sentTo($report));
    }

    public function test_routing_is_announced_live_to_each_department(): void
    {
        Event::fake([IncidentRouted::class]);
        $fire = Incident::factory()->create(['disaster_type_id' => $this->type('fire')]);

        $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/verify");

        $expected = Department::whereIn('code', ['FIRE', 'HEALTH', 'POLICE'])->pluck('department_id')
            ->map(fn ($id) => "private-departments.{$id}")->sort()->values()->all();

        Event::assertDispatched(IncidentRouted::class, function (IncidentRouted $event) use ($expected) {
            $channels = collect($event->broadcastOn())->pluck('name')->sort()->values()->all();

            return $channels === $expected && $event->broadcastAs() === 'incident.routed';
        });
    }

    public function test_later_stage_changes_reach_the_departments_working_on_it(): void
    {
        $incident = Incident::factory()->verified()->create(['disaster_type_id' => $this->type('road-emergency')]);
        $incident->routeToDepartments();
        Event::fake([IncidentStatusChanged::class]);

        $incident->moveTo(IncidentStatus::ResponseDispatched, $this->govOfficer);

        $police = Department::where('code', 'POLICE')->value('department_id');
        Event::assertDispatched(IncidentStatusChanged::class, function (IncidentStatusChanged $event) use ($police) {
            $channels = collect($event->broadcastOn())->pluck('name');

            return $channels->contains("private-departments.{$police}")
                && $event->broadcastWith()['department_waiting'][$police] === 0; // it now has a team
        });
    }

    public function test_department_officers_see_only_their_own_departments_incidents(): void
    {
        $fire = Incident::factory()->verified()->create(['disaster_type_id' => $this->type('fire'), 'location_note' => 'Fire Street']);
        $flood = Incident::factory()->verified()->create(['disaster_type_id' => $this->type('flood'), 'location_note' => 'Flood Street']);
        $fire->routeToDepartments();
        $flood->routeToDepartments();

        $this->actingAs($this->officerOf('FIRE'))->get('/department/incidents')
            ->assertOk()
            ->assertSee('Fire Street')
            ->assertSee('Also sent to Hospitals and Ambulance Services and Police Department.')
            ->assertDontSee('Flood Street');
    }

    public function test_the_tabs_split_incidents_by_stage(): void
    {
        $waiting = Incident::factory()->verified()->create(['disaster_type_id' => $this->type('fire'), 'location_note' => 'Waiting Street']);
        $responding = Incident::factory()->create([
            'disaster_type_id' => $this->type('fire'), 'location_note' => 'Responding Street',
            'status' => IncidentStatus::ResponseDispatched, 'verified_at' => now(),
        ]);
        $waiting->routeToDepartments();
        $responding->routeToDepartments();
        $officer = $this->officerOf('FIRE');

        $this->actingAs($officer)->get('/department/incidents')
            ->assertSee('Waiting Street')->assertDontSee('Responding Street');
        $this->actingAs($officer)->get('/department/incidents?show=responding')
            ->assertSee('Responding Street')->assertDontSee('Waiting Street');
    }

    public function test_only_department_officers_can_open_the_incidents_page(): void
    {
        foreach ([Role::Civilian, Role::Responder, Role::GovernmentOfficer, Role::Admin] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/department/incidents')->assertForbidden();
        }
    }

    public function test_the_dashboard_and_navbar_show_what_needs_a_team(): void
    {
        $fire = Incident::factory()->verified()->create(['disaster_type_id' => $this->type('fire'), 'location_note' => 'Clock Tower']);
        $fire->routeToDepartments();

        $this->actingAs($this->officerOf('FIRE'))->get('/dashboard')
            ->assertSee('Clock Tower')
            ->assertSee('1<span class="visually-hidden"> need a team</span>', false);
    }

    public function test_the_report_page_says_where_the_report_was_sent(): void
    {
        $fire = Incident::factory()->create(['disaster_type_id' => $this->type('fire')]);
        $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/verify");

        $this->actingAs($fire->reporter)->get("/reports/{$fire->id}")
            ->assertSee('Sent to Fire and Rescue Services, Hospitals and Ambulance Services and Police Department.');
    }
}
