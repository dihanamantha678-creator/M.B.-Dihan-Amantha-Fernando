<?php

namespace Tests\Feature\Admin;

use App\Enums\FacilityType;
use App\Enums\Role;
use App\Events\MapChanged;
use App\Http\Requests\Admin\EvacuationRouteRequest;
use App\Models\ActivityLog;
use App\Models\EvacuationRoute;
use App\Models\Facility;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Admins manage the shelters, hospitals and evacuation routes on the map (C09, FR-49). */
class MapPlacesAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([MapChanged::class]);
        $this->admin = User::factory()->create(['role' => Role::Admin]);
    }

    private function shelter(): Facility
    {
        return Facility::create([
            'type' => FacilityType::Shelter, 'name' => 'Galle Municipal Hall Shelter', 'district' => 'Galle',
            'latitude' => 6.0350, 'longitude' => 80.2170, 'capacity' => 300,
        ]);
    }

    private function route(): EvacuationRoute
    {
        return EvacuationRoute::create([
            'name' => 'Galle coast to Karapitiya', 'district' => 'Galle',
            'path' => [[6.027, 80.217], [6.04, 80.219], [6.066, 80.224]],
        ]);
    }

    private function facilityForm(array $changes = []): array
    {
        return [
            'type' => 'hospital', 'name' => 'Teaching Hospital Karapitiya', 'district' => 'Galle',
            'address' => 'Karapitiya', 'latitude' => '6.066', 'longitude' => '80.224',
            'capacity' => '', 'phone' => '091 223-2250', ...$changes,
        ];
    }

    private function routeForm(array $changes = []): array
    {
        return [
            'name' => 'Galle Fort to the Municipal Hall', 'district' => 'Galle', 'description' => 'Tsunami route inland.',
            'points' => "6.0270, 80.2170\n\n6.0310 80.2165\r\n6.0350, 80.2170\n", ...$changes,
        ];
    }

    public function test_only_admins_can_manage_places(): void
    {
        $shelter = $this->shelter();

        foreach ([Role::Civilian, Role::Responder, Role::DepartmentOfficer, Role::GovernmentOfficer] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('admin.places.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.facilities.store'), $this->facilityForm())->assertForbidden();
            $this->actingAs($user)->delete(route('admin.facilities.destroy', $shelter))->assertForbidden();
            $this->actingAs($user)->post(route('admin.evacuation-routes.store'), $this->routeForm())->assertForbidden();
        }

        $this->assertSame(1, Facility::count());
        $this->assertSame(0, EvacuationRoute::count());
    }

    public function test_the_list_shows_every_place_with_links_to_the_map_and_its_form(): void
    {
        $shelter = $this->shelter();
        $route = $this->route();

        $this->actingAs($this->admin)->get(route('admin.places.index'))->assertOk()
            ->assertSee('Shelters and hospitals (1)')
            ->assertSee('Galle Municipal Hall Shelter')
            ->assertSee('300 people')
            ->assertSee(route('admin.facilities.edit', $shelter))
            ->assertSee('/map?focus=place-'.$shelter->id, false)
            ->assertSee('Evacuation routes (1)')
            ->assertSee('Galle coast to Karapitiya')
            ->assertSee(route('admin.evacuation-routes.edit', $route))
            ->assertSee('/map?focus=route-'.$route->id, false);

        // And the way in, from the admin dashboard and the map.
        $this->actingAs($this->admin)->get('/dashboard')->assertSee(route('admin.places.index'));
        $this->actingAs($this->admin)->get('/map')->assertSee('Manage shelters, hospitals and routes');
        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))->get('/map')
            ->assertDontSee('Manage shelters, hospitals and routes');
    }

    public function test_an_admin_adds_a_hospital_and_every_map_is_told(): void
    {
        $this->actingAs($this->admin)->get(route('admin.facilities.create', ['type' => 'hospital']))->assertOk()
            ->assertSee('value="hospital" checked', false)
            ->assertSee('data-place-picker', false);

        $this->actingAs($this->admin)->post(route('admin.facilities.store'), $this->facilityForm())
            ->assertRedirect(route('admin.places.index'))
            ->assertSessionHas('status', 'Teaching Hospital Karapitiya added. It is on the map now.');

        $hospital = Facility::sole();
        $this->assertSame(FacilityType::Hospital, $hospital->type);
        $this->assertSame('0912232250', $hospital->phone); // spaces and dashes taken out
        $this->assertNull($hospital->capacity);
        $this->assertSame(6.066, (float) $hospital->latitude);
        $this->assertDatabaseHas('activity_logs', ['action' => 'facility.created', 'user_id' => $this->admin->id]);
        Event::assertDispatched(MapChanged::class, fn (MapChanged $event) => $event->what === 'places');

        // It is on the map straight away.
        $this->actingAs($this->admin)->getJson('/map/data')->assertJsonFragment(['name' => 'Teaching Hospital Karapitiya', 'type' => 'hospital']);
    }

    public function test_a_place_must_be_complete_and_inside_sri_lanka(): void
    {
        $this->actingAs($this->admin)->from(route('admin.facilities.create'))
            ->post(route('admin.facilities.store'), $this->facilityForm([
                'type' => 'school', 'name' => '', 'district' => 'Atlantis',
                'latitude' => '51.5', 'longitude' => '', 'capacity' => '-5', 'phone' => 'call us',
            ]))
            ->assertRedirect(route('admin.facilities.create'))
            ->assertSessionHasErrors([
                'type' => 'The selected type is invalid.',
                'name' => 'The name field is required.',
                'district' => 'Choose a district from the list.',
                'latitude' => 'This location is outside Sri Lanka.',
                'longitude' => 'Click the map, or enter the longitude.',
                'capacity' => 'Enter the number of people, for example 300.',
                'phone' => 'Enter a phone number, for example 0112345678.',
            ]);

        $this->shelter();
        $this->actingAs($this->admin)->post(route('admin.facilities.store'), $this->facilityForm(['name' => 'Galle Municipal Hall Shelter']))
            ->assertSessionHasErrors(['name' => 'There is already a shelter or hospital with this name.']);

        $this->assertSame(1, Facility::count());
    }

    public function test_an_admin_edits_and_removes_a_shelter(): void
    {
        $shelter = $this->shelter();

        $this->actingAs($this->admin)->get(route('admin.facilities.edit', $shelter))->assertOk()
            ->assertSee('value="6.035"', false)
            ->assertSee('Remove shelter');

        $this->actingAs($this->admin)->put(route('admin.facilities.update', $shelter), $this->facilityForm([
            'type' => 'shelter', 'name' => 'Galle Municipal Hall Shelter', 'capacity' => '450', 'phone' => '',
        ]))->assertRedirect(route('admin.places.index'));
        $this->assertSame(450, $shelter->fresh()->capacity);

        $this->actingAs($this->admin)->delete(route('admin.facilities.destroy', $shelter))
            ->assertRedirect(route('admin.places.index'))
            ->assertSessionHas('status', 'Galle Municipal Hall Shelter removed from the map.');
        $this->assertModelMissing($shelter);
        $this->assertSame(['facility.updated', 'facility.removed'], ActivityLog::orderBy('activity_log_id')->pluck('action')->all());
        Event::assertDispatchedTimes(MapChanged::class, 2);
    }

    public function test_an_admin_adds_a_route_from_the_points_box(): void
    {
        $this->actingAs($this->admin)->get(route('admin.evacuation-routes.create'))->assertOk()
            ->assertSee('data-route-drawer', false)
            ->assertSee('Follow the roads');

        $this->actingAs($this->admin)->post(route('admin.evacuation-routes.store'), $this->routeForm())
            ->assertRedirect(route('admin.places.index'));

        // Blank lines skipped, Windows line ends and "lat lng" without a comma both read.
        $route = EvacuationRoute::sole();
        $this->assertSame([[6.027, 80.217], [6.031, 80.2165], [6.035, 80.217]], $route->path);
        $this->assertDatabaseHas('activity_logs', ['action' => 'evacuation_route.created']);
        Event::assertDispatched(MapChanged::class, fn (MapChanged $event) => $event->what === 'places');
    }

    public function test_bad_points_are_pointed_out_by_line(): void
    {
        $this->actingAs($this->admin)->post(route('admin.evacuation-routes.store'), $this->routeForm([
            'points' => "6.0270, 80.2170\nnear the bus stand\n80.2170, 6.0270",
        ]))->assertSessionHasErrors(['points']);

        $problems = session('errors')->get('points');
        $this->assertSame([
            "Line 2 isn't a point. Write it as latitude, longitude, for example 6.9271, 79.8612.",
            'Line 3 is outside Sri Lanka. Check that the latitude comes first.',
        ], $problems);

        $this->actingAs($this->admin)->post(route('admin.evacuation-routes.store'), $this->routeForm(['points' => '6.0270, 80.2170']))
            ->assertSessionHasErrors(['points' => 'A route needs at least 2 points: where it starts and its safe end.']);

        $this->assertSame(0, EvacuationRoute::count());
    }

    public function test_an_admin_edits_and_removes_a_route(): void
    {
        $route = $this->route();

        // The edit form shows the line as text, one point per line.
        $this->actingAs($this->admin)->get(route('admin.evacuation-routes.edit', $route))->assertOk()
            ->assertSee("6.027, 80.217\n6.04, 80.219\n6.066, 80.224", false);
        $this->assertSame("6.027, 80.217\n6.04, 80.219\n6.066, 80.224", EvacuationRouteRequest::pointsText($route->path));

        $this->actingAs($this->admin)->put(route('admin.evacuation-routes.update', $route), $this->routeForm(['name' => 'Galle coast to Karapitiya']))
            ->assertRedirect(route('admin.places.index'));
        $this->assertSame(3, count($route->fresh()->path));
        $this->assertSame('Tsunami route inland.', $route->fresh()->description);

        $this->actingAs($this->admin)->delete(route('admin.evacuation-routes.destroy', $route))->assertRedirect(route('admin.places.index'));
        $this->assertModelMissing($route);
        Event::assertDispatchedTimes(MapChanged::class, 2);
    }
}
