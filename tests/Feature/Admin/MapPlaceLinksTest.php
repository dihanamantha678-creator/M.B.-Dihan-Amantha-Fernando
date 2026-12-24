<?php

namespace Tests\Feature\Admin;

use App\Enums\FacilityType;
use App\Enums\Role;
use App\Events\MapChanged;
use App\Models\Department;
use App\Models\EvacuationRoute;
use App\Models\Facility;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EvacuationRouteSeeder;
use Database\Seeders\FacilitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The map places are linked to the rest of the system: a shelter or hospital is run by a
 * department, and an evacuation route is planned by a department and can end at a place.
 */
class MapPlaceLinksTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Department $dmc;

    private Department $health;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([MapChanged::class]);
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->dmc = Department::create(['name' => 'Disaster Management Centre', 'code' => 'DMC']);
        $this->health = Department::create(['name' => 'Hospitals and Ambulance Services', 'code' => 'HEALTH']);
    }

    private function hospital(): Facility
    {
        return Facility::create([
            'type' => FacilityType::Hospital, 'department_id' => $this->health->id, 'name' => 'Teaching Hospital Karapitiya',
            'district' => 'Galle', 'latitude' => 6.0660, 'longitude' => 80.2240,
        ]);
    }

    private function routeForm(array $changes = []): array
    {
        return [
            'name' => 'Galle coast to Karapitiya', 'district' => 'Galle', 'description' => 'Inland route.',
            'points' => "6.0270, 80.2170\n6.0400, 80.2190\n6.0660, 80.2240", ...$changes,
        ];
    }

    public function test_an_admin_chooses_the_department_that_runs_a_shelter(): void
    {
        $this->actingAs($this->admin)->get(route('admin.facilities.create', ['type' => 'shelter']))->assertOk()
            ->assertSee('Run by')
            ->assertSee('<option value="'.$this->dmc->id.'" >Disaster Management Centre</option>', false);

        $this->actingAs($this->admin)->post(route('admin.facilities.store'), [
            'type' => 'shelter', 'department_id' => (string) $this->dmc->id, 'name' => 'Galle Municipal Hall Shelter',
            'district' => 'Galle', 'latitude' => '6.035', 'longitude' => '80.217',
        ])->assertRedirect(route('admin.places.index'));

        $shelter = Facility::where('name', 'Galle Municipal Hall Shelter')->firstOrFail();
        $this->assertTrue($shelter->department->is($this->dmc));
        $this->assertTrue($this->dmc->facilities->contains($shelter));

        $this->actingAs($this->admin)->get(route('admin.facilities.edit', $shelter))->assertOk()
            ->assertSee('<option value="'.$this->dmc->id.'" selected>Disaster Management Centre</option>', false);
        $this->actingAs($this->admin)->get(route('admin.places.index'))->assertOk()
            ->assertSeeInOrder(['Run by', 'Galle Municipal Hall Shelter', 'Disaster Management Centre']);
    }

    public function test_an_admin_chooses_who_planned_a_route_and_where_it_ends(): void
    {
        $hospital = $this->hospital();

        $this->actingAs($this->admin)->get(route('admin.evacuation-routes.create'))->assertOk()
            ->assertSee('Planned by')
            ->assertSee('Ends at')
            ->assertSee('<optgroup label="Galle">', false)
            ->assertSee('Open ground, not a building');

        $this->actingAs($this->admin)->post(route('admin.evacuation-routes.store'), $this->routeForm([
            'department_id' => (string) $this->dmc->id, 'facility_id' => (string) $hospital->id,
        ]))->assertRedirect(route('admin.places.index'));

        $route = EvacuationRoute::firstOrFail();
        $this->assertTrue($route->department->is($this->dmc));
        $this->assertTrue($route->destination->is($hospital));
        $this->assertTrue($hospital->evacuationRoutes->contains($route));
        $this->assertTrue($this->dmc->evacuationRoutes->contains($route));

        $this->actingAs($this->admin)->get(route('admin.places.index'))->assertOk()
            ->assertSeeInOrder(['Ends at', 'Planned by', 'Galle coast to Karapitiya', 'Teaching Hospital Karapitiya', 'Disaster Management Centre']);
    }

    public function test_the_links_are_optional(): void
    {
        $this->actingAs($this->admin)->post(route('admin.evacuation-routes.store'), $this->routeForm([
            'department_id' => '', 'facility_id' => '',
        ]))->assertRedirect(route('admin.places.index'));

        $route = EvacuationRoute::firstOrFail();
        $this->assertNull($route->department_id);
        $this->assertNull($route->facility_id);
        $this->actingAs($this->admin)->get(route('admin.places.index'))->assertSee('Open ground');
    }

    public function test_a_link_must_point_at_a_real_department_or_place(): void
    {
        $this->actingAs($this->admin)->from(route('admin.evacuation-routes.create'))
            ->post(route('admin.evacuation-routes.store'), $this->routeForm(['department_id' => '999', 'facility_id' => '999']))
            ->assertRedirect(route('admin.evacuation-routes.create'))
            ->assertSessionHasErrors([
                'department_id' => 'Choose a department from the list.',
                'facility_id' => 'Choose a shelter or hospital from the list.',
            ]);

        $this->actingAs($this->admin)->post(route('admin.facilities.store'), [
            'type' => 'shelter', 'department_id' => '999', 'name' => 'X', 'district' => 'Galle', 'latitude' => '6.035', 'longitude' => '80.217',
        ])->assertSessionHasErrors(['department_id' => 'Choose a department from the list.']);

        $this->assertSame(0, EvacuationRoute::count());
        $this->assertSame(0, Facility::count());
    }

    public function test_removing_a_place_or_a_department_only_clears_the_link(): void
    {
        $hospital = $this->hospital();
        $route = EvacuationRoute::create([...$this->routeForm(), 'path' => [[6.027, 80.217], [6.066, 80.224]],
            'department_id' => $this->dmc->id, 'facility_id' => $hospital->id]);

        $this->actingAs($this->admin)->delete(route('admin.facilities.destroy', $hospital))->assertRedirect();
        $this->assertNull($route->fresh()->facility_id);
        $this->assertSame($this->dmc->id, $route->fresh()->department_id);

        $this->dmc->delete();
        $this->assertNull($route->fresh()->department_id);
        $this->assertSame(1, EvacuationRoute::count());
    }

    public function test_the_map_says_who_runs_a_place_and_where_a_route_ends(): void
    {
        $hospital = $this->hospital();
        $route = EvacuationRoute::create([...$this->routeForm(), 'path' => [[6.027, 80.217], [6.066, 80.224]],
            'department_id' => $this->dmc->id, 'facility_id' => $hospital->id]);

        $this->actingAs(User::factory()->create())->getJson('/map/data')->assertOk()
            ->assertJsonFragment(['id' => $hospital->id, 'department' => 'Hospitals and Ambulance Services'])
            ->assertJsonFragment(['id' => $route->id, 'department' => 'Disaster Management Centre', 'ends_at' => 'Teaching Hospital Karapitiya']);
    }

    public function test_the_sample_places_and_routes_are_linked(): void
    {
        Department::query()->delete();
        $this->seed([DepartmentSeeder::class, FacilitySeeder::class, EvacuationRouteSeeder::class]);

        $dmc = Department::where('code', 'DMC')->firstOrFail();
        $health = Department::where('code', 'HEALTH')->firstOrFail();

        $this->assertSame(0, Facility::whereNull('department_id')->count());
        $this->assertSame(0, Facility::hospitals()->where('department_id', '!=', $health->id)->count());
        $this->assertSame(0, Facility::shelters()->where('department_id', '!=', $dmc->id)->count());
        $this->assertSame(0, EvacuationRoute::where('department_id', '!=', $dmc->id)->orWhereNull('department_id')->count());

        $ends = EvacuationRoute::with('destination')->get()->mapWithKeys(fn ($r) => [$r->name => $r->destination?->name]);
        $this->assertSame([
            'Galle coast to Karapitiya' => 'Teaching Hospital Karapitiya',
            'Kolonnawa to Kotikawatta high ground' => null,
            'Ratnapura town to the hillside shelter' => 'Ratnapura Community Centre Shelter',
        ], $ends->sortKeys()->all());
    }
}
