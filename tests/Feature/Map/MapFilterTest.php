<?php

namespace Tests\Feature\Map;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\Severity;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The map, 8.4: filters by disaster type, severity and stage (FR-51). The browser does the
 * hiding (resources/js/map.js); these tests check the page gives it the right choices and data.
 */
class MapFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class]);
    }

    public function test_the_filter_bar_offers_every_type_and_severity(): void
    {
        $page = $this->actingAs(User::factory()->create())->get('/map')->assertOk()
            ->assertSee('data-map-filters', false)
            ->assertSee('data-map-filter="type"', false)
            ->assertSee('data-map-filter="severity"', false)
            ->assertSee('data-map-filter="stage"', false);

        foreach (DisasterType::all() as $type) {
            $page->assertSee('value="'.$type->id.'" checked', false)->assertSee($type->name);
        }
        foreach (Severity::cases() as $severity) {
            $page->assertSee($severity->value.' '.$severity->label());
        }
    }

    public function test_the_stage_choices_match_what_each_person_sees(): void
    {
        // Civilians see verified incidents only, so there is no "waiting" choice for them.
        $civilian = $this->actingAs(User::factory()->create())->get('/map')->getContent();
        $officer = $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))->get('/map')->getContent();

        foreach (IncidentStatus::beingHandledCases() as $stage) {
            $this->assertStringContainsString('value="'.$stage->value.'" checked', $civilian);
            $this->assertStringContainsString('value="'.$stage->value.'" checked', $officer);
        }
        $this->assertStringNotContainsString('value="reported" checked', $civilian);
        $this->assertStringContainsString('value="reported" checked', $officer);
        $this->assertStringContainsString('Waiting to be verified', $officer);
        $this->assertStringNotContainsString('value="closed" checked', $officer);
    }

    public function test_each_incident_carries_what_the_filters_need(): void
    {
        $fire = DisasterType::where('slug', 'fire')->firstOrFail();
        $incident = Incident::factory()->create([
            'disaster_type_id' => $fire->id,
            'status' => IncidentStatus::AreaEvacuated,
            'severity' => Severity::Severe,
        ]);
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->getJson('/map/data')
            ->assertJsonFragment(['id' => $incident->id, 'type_id' => $fire->id, 'severity' => 4, 'status' => 'area_evacuated']);

        $this->actingAs($viewer)->get('/map')->assertOk()
            ->assertSee('<li data-map-incident data-type="'.$fire->id.'" data-severity="4" data-status="area_evacuated">', false)
            ->assertSee('No emergencies match these filters.');
    }
}
