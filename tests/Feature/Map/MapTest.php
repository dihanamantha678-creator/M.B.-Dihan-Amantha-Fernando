<?php

namespace Tests\Feature\Map;

use App\Enums\FacilityType;
use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\Severity;
use App\Models\DisasterType;
use App\Models\EvacuationRoute;
use App\Models\Facility;
use App\Models\Incident;
use App\Models\User;
use App\Support\Directions;
use App\Support\Distance;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\EvacuationRouteSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The GIS map. 8.1: active incidents by severity (FR-45) and their danger circles (FR-46).
 * 8.2: shelters and hospitals (FR-47) and evacuation routes (FR-50), each incident linked to the
 * route through its alert area.
 */
class MapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class]);
    }

    private function incident(IncidentStatus $status, array $attributes = []): Incident
    {
        return Incident::factory()->create([
            'disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id'),
            'status' => $status,
            'severity' => Severity::Serious,
            ...$attributes,
        ]);
    }

    private function mapIdsFor(User $user): array
    {
        return collect($this->actingAs($user)->getJson('/map/data')->assertOk()->json('incidents'))
            ->pluck('id')->sort()->values()->all();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/map')->assertRedirect('/login');
        $this->getJson('/map/data')->assertUnauthorized();
    }

    public function test_everyone_sees_verified_incidents_that_are_still_being_handled(): void
    {
        $waiting = $this->incident(IncidentStatus::Reported);
        $checking = $this->incident(IncidentStatus::UnderInvestigation);
        $teamSent = $this->incident(IncidentStatus::ResponseDispatched);
        $this->incident(IncidentStatus::Closed);
        $this->incident(IncidentStatus::Rejected);

        foreach ([Role::Civilian, Role::Responder, Role::DepartmentOfficer] as $role) {
            $this->assertSame([$checking->id, $teamSent->id], $this->mapIdsFor(User::factory()->create(['role' => $role])), $role->value);
        }

        // The person who sent the waiting report doesn't see it on the map either: it isn't checked yet.
        $this->assertNotContains($waiting->id, $this->mapIdsFor($waiting->reporter));
    }

    public function test_government_officers_and_admins_also_see_reports_waiting_to_be_verified(): void
    {
        $waiting = $this->incident(IncidentStatus::Reported);
        $checking = $this->incident(IncidentStatus::UnderInvestigation);

        foreach ([Role::GovernmentOfficer, Role::Admin] as $role) {
            $officer = User::factory()->create(['role' => $role]);
            $this->assertSame([$waiting->id, $checking->id], $this->mapIdsFor($officer));

            $this->actingAs($officer)->getJson('/map/data')
                ->assertJsonFragment(['id' => $waiting->id, 'verified' => false])
                ->assertJsonFragment(['id' => $checking->id, 'verified' => true]);
        }
    }

    public function test_each_incident_has_its_severity_colour_and_its_alert_radius(): void
    {
        $fire = $this->incident(IncidentStatus::UnderInvestigation, ['severity' => Severity::Critical]);
        $flood = $this->incident(IncidentStatus::UnderInvestigation, [
            'disaster_type_id' => DisasterType::where('slug', 'flood')->value('disaster_type_id'),
            'severity' => Severity::Minor,
        ]);

        $this->actingAs(User::factory()->create())->getJson('/map/data')
            ->assertJsonFragment(['id' => $fire->id, 'colour' => Severity::Critical->colour(), 'radius_m' => 2000, 'severity_label' => 'Critical'])
            ->assertJsonFragment(['id' => $flood->id, 'colour' => Severity::Minor->colour(), 'radius_m' => 10000, 'type' => 'Flood']);
    }

    public function test_the_map_never_shows_who_reported_or_what_they_wrote(): void
    {
        $reporter = User::factory()->create(['name' => 'Kamala Silva', 'phone' => '0779998887']);
        $this->incident(IncidentStatus::UnderInvestigation, [
            'reported_by' => $reporter->id,
            'description' => 'My neighbour Sunil at number 12 is trapped',
        ]);

        $json = $this->actingAs(User::factory()->create())->getJson('/map/data')->getContent();

        foreach (['Kamala Silva', '0779998887', 'Sunil', 'reported_by', 'description'] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }
    }

    public function test_only_people_who_may_open_a_report_get_a_link_to_it(): void
    {
        $fire = $this->incident(IncidentStatus::UnderInvestigation);
        $link = route('incidents.show', $fire);

        $this->actingAs(User::factory()->create())->getJson('/map/data')
            ->assertJsonFragment(['id' => $fire->id, 'url' => null]);
        $this->actingAs($fire->reporter)->getJson('/map/data')
            ->assertJsonFragment(['id' => $fire->id, 'url' => $link]);
        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))->getJson('/map/data')
            ->assertJsonFragment(['id' => $fire->id, 'url' => $link]);
    }

    public function test_the_map_page_has_the_map_the_key_and_a_list_of_the_same_incidents(): void
    {
        $fire = $this->incident(IncidentStatus::ResponseDispatched, ['location_note' => 'Galle Road, Kollupitiya']);
        $person = User::factory()->create(['latitude' => 6.9147, 'longitude' => 79.8520]);

        $this->actingAs($person)->get('/map')->assertOk()
            ->assertSee('id="dmeas-map"', false)
            ->assertSee('data-home-lat="6.9147"', false)
            ->assertSee('id="map-incidents"', false)
            ->assertSee('3 Serious')
            ->assertSee('Your home')
            ->assertDontSee('Waiting to be verified')
            ->assertSee('Active emergencies (1)')
            ->assertSee('Galle Road, Kollupitiya')
            ->assertSee('data-map-focus="incident-'.$fire->id.'"', false)
            ->assertSee('href="'.route('map.index').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_an_empty_map_says_so(): void
    {
        $this->actingAs(User::factory()->create())->get('/map')->assertOk()
            ->assertSee('There are no active emergencies right now.');
    }

    public function test_the_menu_is_one_list_that_is_a_side_rail_on_wide_screens_and_slides_out_on_phones(): void
    {
        // Part 11: the same <nav> is the rail (992 px and wider) and the slide-out menu, opened by the menu button.
        foreach ([Role::Admin, Role::GovernmentOfficer, Role::Civilian] as $role) {
            $page = $this->actingAs(User::factory()->create(['role' => $role]))->get('/map')->assertOk()
                ->assertSee('<nav class="app-rail offcanvas-lg offcanvas-start" id="appNav"', false)
                ->assertSee('data-bs-target="#appNav"', false)
                ->getContent();

            $this->assertSame(1, substr_count($page, '<nav class="app-rail'), 'the menu is written once');
            $this->assertMatchesRegularExpression('/<a class="rail-link active" href="'.preg_quote(route('map.index'), '/').'"\s+aria-current="page"/', $page);
        }
    }

    // ---------- 8.2 ----------

    private function shelter(array $attributes = []): Facility
    {
        return Facility::create([
            'type' => FacilityType::Shelter, 'name' => 'Kollupitiya Temple Hall', 'district' => 'Colombo',
            'address' => '12 Temple Road, Colombo 03', 'latitude' => 6.9120, 'longitude' => 79.8500,
            'capacity' => 300, 'phone' => '011 234 5678', ...$attributes,
        ]);
    }

    private function hospital(): Facility
    {
        return Facility::create([
            'type' => FacilityType::Hospital, 'name' => 'National Hospital of Sri Lanka', 'district' => 'Colombo',
            'latitude' => 6.9187, 'longitude' => 79.8676, 'phone' => '011 269 1111',
        ]);
    }

    private function route(): EvacuationRoute
    {
        return EvacuationRoute::create([
            'name' => 'Kolonnawa to Kotikawatta high ground', 'district' => 'Colombo',
            'description' => 'Flood route away from the canal towards higher ground.',
            'path' => [[6.9333, 79.8889], [6.9370, 79.8950], [6.9450, 79.9100]],
        ]);
    }

    public function test_everyone_sees_the_shelters_hospitals_and_routes(): void
    {
        $shelter = $this->shelter();
        $hospital = $this->hospital();
        $route = $this->route();

        foreach ([Role::Civilian, Role::Responder, Role::GovernmentOfficer] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->getJson('/map/data')->assertOk()
                ->assertJsonFragment([
                    'id' => $shelter->id, 'type' => 'shelter', 'type_label' => 'Shelter', 'name' => 'Kollupitiya Temple Hall',
                    'address' => '12 Temple Road, Colombo 03', 'capacity' => 300, 'phone' => '011 234 5678', 'phone_link' => 'tel:0112345678',
                ])
                ->assertJsonFragment(['id' => $hospital->id, 'type' => 'hospital', 'capacity' => null])
                ->assertJsonFragment(['id' => $route->id, 'name' => 'Kolonnawa to Kotikawatta high ground',
                    // In order: the last point is the safe end, where the map puts the flag.
                    'path' => [[6.9333, 79.8889], [6.937, 79.895], [6.945, 79.91]]]);
        }
    }

    public function test_distance_and_directions_start_from_the_persons_home(): void
    {
        $shelter = $this->shelter();

        $this->actingAs(User::factory()->create(['latitude' => 6.9147, 'longitude' => 79.8520]))->getJson('/map/data')
            ->assertJsonFragment(['id' => $shelter->id, 'distance_km' => 0.4, 'distance_text' => '400 m',
                'directions_url' => Directions::url(6.9120, 79.8500, 6.9147, 79.8520)]);

        // No home saved: no distance, and Google Maps asks for the start.
        $this->actingAs(User::factory()->create())->getJson('/map/data')
            ->assertJsonFragment(['id' => $shelter->id, 'distance_km' => null, 'distance_text' => null, 'directions_url' => Directions::url(6.9120, 79.8500)]);
    }

    public function test_the_page_lists_the_nearest_places_and_every_route(): void
    {
        $shelter = $this->shelter();
        $this->hospital();
        $route = $this->route();
        // Far away: not one of the 6 nearest... but still on the map.
        foreach (range(1, 6) as $i) {
            $this->shelter(['name' => "Jaffna shelter {$i}", 'district' => 'Jaffna', 'latitude' => 9.66, 'longitude' => 80.02]);
        }
        $person = User::factory()->create(['latitude' => 6.9147, 'longitude' => 79.8520]);

        $this->actingAs($person)->get('/map')->assertOk()
            ->assertSeeInOrder(['Nearest shelters and hospitals', 'Kollupitiya Temple Hall', '400 m from your home', 'National Hospital of Sri Lanka'])
            ->assertSee('data-map-focus="place-'.$shelter->id.'"', false)
            ->assertSee('Evacuation routes (1)')
            ->assertSee('Flood route away from the canal towards higher ground.')
            ->assertSee('data-map-focus="route-'.$route->id.'"', false)
            ->assertSee('id="map-facilities"', false)
            ->assertSee('id="map-routes"', false)
            ->assertSee('Hospital')
            ->assertSee('safe end');

        $page = $this->actingAs($person)->get('/map')->getContent();
        $list = substr($page, strpos($page, 'Nearest shelters and hospitals'), strpos($page, 'Evacuation routes (') - strpos($page, 'Nearest shelters and hospitals'));
        $this->assertSame(6, substr_count($list, 'data-map-focus="place-'));
        $this->assertStringNotContainsString('Jaffna shelter 6', $list);
    }

    public function test_without_a_home_the_page_asks_for_one(): void
    {
        $this->shelter();

        $this->actingAs(User::factory()->create())->get('/map')->assertOk()
            ->assertSee('to see the ones closest to you. Every shelter and hospital is on the map.')
            ->assertSee('Evacuation routes (0)')
            ->assertSee('No evacuation routes are listed yet.');
    }

    private function galleRoute(): EvacuationRoute
    {
        return EvacuationRoute::create([
            'name' => 'Galle coast to Karapitiya', 'district' => 'Galle', 'description' => 'Inland route.',
            'path' => [[6.0270, 80.2170], [6.0400, 80.2190], [6.0660, 80.2240]],
        ]);
    }

    private function mapIncident(User $user, Incident $incident): array
    {
        return collect($this->actingAs($user)->getJson('/map/data')->json('incidents'))->firstWhere('id', $incident->id);
    }

    public function test_an_incident_links_to_the_nearest_route_that_passes_through_its_alert_area(): void
    {
        $kolonnawa = $this->route();
        $this->galleRoute();
        $viewer = User::factory()->create();

        // A fire (2 km alert area) about 450 m from the Kolonnawa route.
        $near = $this->incident(IncidentStatus::UnderInvestigation, ['latitude' => 6.9415, 'longitude' => 79.8950]);
        $km = Distance::toPathKm(6.9415, 79.8950, $kolonnawa->path);
        $this->assertLessThan(1, $km);
        $this->assertSame(
            ['id' => $kolonnawa->id, 'name' => 'Kolonnawa to Kotikawatta high ground', 'distance_text' => Distance::text($km)],
            $this->mapIncident($viewer, $near)['route'],
        );

        // About 6 km away: outside a fire's 2 km area, so no route...
        $far = $this->incident(IncidentStatus::UnderInvestigation, ['latitude' => 6.9800, 'longitude' => 79.8500]);
        $this->assertNull($this->mapIncident($viewer, $far)['route']);

        // ...but inside a flood's 10 km area, so the flood gets it.
        $flood = $this->incident(IncidentStatus::UnderInvestigation, [
            'latitude' => 6.9800, 'longitude' => 79.8500, 'disaster_type_id' => DisasterType::where('slug', 'flood')->value('disaster_type_id'),
        ]);
        $this->assertSame($kolonnawa->id, $this->mapIncident($viewer, $flood)['route']['id']);
    }

    public function test_the_map_lists_the_route_link_and_each_routes_length(): void
    {
        $route = $this->route();
        $this->incident(IncidentStatus::UnderInvestigation, ['latitude' => 6.9370, 'longitude' => 79.8960]);

        $this->actingAs(User::factory()->create())->get('/map')->assertOk()
            ->assertSee('Nearest evacuation route: Kolonnawa to Kotikawatta high ground')
            ->assertSee('data-map-focus="route-'.$route->id.'"', false)
            ->assertSee('Show route')
            ->assertSee('Colombo, '.Distance::text($route->lengthKm()).' long.');

        $this->actingAs(User::factory()->create())->getJson('/map/data')
            ->assertJsonFragment(['id' => $route->id, 'length_text' => Distance::text($route->lengthKm())]);
    }

    public function test_the_report_page_shows_the_nearest_route_with_a_link_to_it_on_the_map(): void
    {
        $route = $this->route();
        $incident = $this->incident(IncidentStatus::UnderInvestigation, ['latitude' => 6.9370, 'longitude' => 79.8960]);

        $this->actingAs($incident->reporter)->get(route('incidents.show', $incident))->assertOk()
            ->assertSee('Nearest evacuation route:')
            ->assertSee('Kolonnawa to Kotikawatta high ground')
            ->assertSee('/map?focus=route-'.$route->id, false);

        $far = $this->incident(IncidentStatus::UnderInvestigation, ['latitude' => 6.0000, 'longitude' => 80.5000, 'district' => 'Matara']);
        $this->actingAs($far->reporter)->get(route('incidents.show', $far))->assertOk()
            ->assertDontSee('Nearest evacuation route:');

        // Right next to the route, but over: no way out is needed any more.
        foreach ([IncidentStatus::Closed, IncidentStatus::Rejected] as $over) {
            $done = $this->incident($over, ['latitude' => 6.9370, 'longitude' => 79.8960]);
            $this->actingAs($done->reporter)->get(route('incidents.show', $done))->assertOk()
                ->assertDontSee('Nearest evacuation route:');
        }
    }

    public function test_the_report_page_says_where_the_nearest_route_ends(): void
    {
        $route = $this->route();
        $shelter = $this->shelter(['name' => 'Kotikawatta Hill School Shelter']);
        $route->update(['facility_id' => $shelter->id]);
        $incident = $this->incident(IncidentStatus::UnderInvestigation, ['latitude' => 6.9370, 'longitude' => 79.8960]);

        $this->actingAs($incident->reporter)->get(route('incidents.show', $incident))->assertOk()
            ->assertSee('Kolonnawa to Kotikawatta high ground')
            ->assertSee('It ends at Kotikawatta Hill School Shelter.');

        $route->update(['facility_id' => null]);
        $this->actingAs($incident->reporter)->get(route('incidents.show', $incident))->assertOk()
            ->assertSee('Nearest evacuation route:')
            ->assertDontSee('It ends at');
    }

    public function test_the_sample_routes_follow_roads_and_seeding_again_updates_them(): void
    {
        $this->seed(EvacuationRouteSeeder::class);
        $this->seed(EvacuationRouteSeeder::class);

        $this->assertSame(3, EvacuationRoute::count());
        foreach (EvacuationRoute::all() as $route) {
            // Many corners: the line bends with the roads instead of cutting across houses.
            $this->assertGreaterThan(20, count($route->path), $route->name);
        }

        // The Galle route ends at the hospital: its last point is the safe end.
        $galle = EvacuationRoute::where('name', 'Galle coast to Karapitiya')->firstOrFail();
        [$lat, $lng] = $galle->path[array_key_last($galle->path)];
        $this->assertLessThan(0.1, Distance::km($lat, $lng, 6.0660, 80.2240));
        $this->assertEqualsWithDelta(5.3, $galle->lengthKm(), 0.2);
    }

    public function test_a_route_is_in_use_only_while_a_verified_emergency_reaches_it(): void
    {
        $kolonnawa = $this->route();
        $galle = $this->galleRoute();
        $officer = User::factory()->create(['role' => Role::GovernmentOfficer]);
        $routes = fn () => collect($this->actingAs($officer)->getJson('/map/data')->json('routes'))->keyBy('id');

        // Nothing going on: both routes are drawn, neither is in use.
        $this->assertFalse($routes()[$kolonnawa->id]['in_use']);
        $this->assertFalse($routes()[$galle->id]['in_use']);

        // A fire in Galle Fort waiting to be verified doesn't count, the same as for alerts.
        $fire = $this->incident(IncidentStatus::Reported, ['latitude' => 6.0290, 'longitude' => 80.2175]);
        $this->assertFalse($routes()[$galle->id]['in_use']);

        // Verified: the Galle route is in use, says what for, and comes first in the list.
        $fire->update(['status' => IncidentStatus::UnderInvestigation]);
        $this->assertTrue($routes()[$galle->id]['in_use']);
        $this->assertSame([['id' => $fire->id, 'type' => 'Fire', 'place' => $fire->placeName()]], $routes()[$galle->id]['in_use_for']);
        $this->assertFalse($routes()[$kolonnawa->id]['in_use']);
        $this->actingAs($officer)->get('/map')->assertOk()
            ->assertSeeInOrder(['Evacuation routes (2)', 'Galle coast to Karapitiya', 'In use now', 'For: Fire in', 'Kolonnawa to Kotikawatta high ground']);

        // Closed: the route stays on the map, and is back to normal by itself.
        $fire->update(['status' => IncidentStatus::Closed]);
        $this->assertCount(2, $routes());
        $this->assertFalse($routes()[$galle->id]['in_use']);
        $this->assertSame([], $routes()[$galle->id]['in_use_for']);
    }
}
