<?php

namespace Tests\Feature\Dashboard;

use App\Enums\FacilityType;
use App\Enums\IncidentStatus;
use App\Enums\Severity;
use App\Models\DisasterType;
use App\Models\Facility;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CivilianDashboardTest extends TestCase
{
    use RefreshDatabase;

    /** Home in Kollupitiya, Colombo. */
    private const HOME_LAT = 6.9147;

    private const HOME_LNG = 79.8520;

    private function civilianAtHome(): User
    {
        return User::factory()->create(['latitude' => self::HOME_LAT, 'longitude' => self::HOME_LNG]);
    }

    private function flood(User $reporter, IncidentStatus $status, float $lat, float $lng, array $extra = []): Incident
    {
        $type = DisasterType::firstOrCreate(['slug' => 'flood'], [
            'name' => 'Flood',
            'alert_radius_km' => 10,
            'safety_instructions' => 'Move to higher ground now.',
        ]);

        return Incident::create(array_merge([
            'reported_by' => $reporter->id,
            'disaster_type_id' => $type->id,
            'severity' => Severity::Serious,
            'description' => 'Water rising near the canal',
            'latitude' => $lat,
            'longitude' => $lng,
            'district' => 'Colombo',
            'location_note' => 'Wellawatte',
            'status' => $status,
        ], $extra));
    }

    public function test_all_clear_when_the_only_verified_incident_is_far_away(): void
    {
        $user = $this->civilianAtHome();
        $this->flood($user, IncidentStatus::UnderInvestigation, 9.6615, 80.0255); // Jaffna

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('No active emergencies near your home');
    }

    public function test_a_verified_incident_near_home_raises_the_alarm_with_distance_and_advice(): void
    {
        $user = $this->civilianAtHome();
        $this->flood(User::factory()->create(), IncidentStatus::ResponseDispatched, 6.8967, 79.8540); // about 2 km away

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('1 active emergency within 10 km of your home')
            ->assertSee('Wellawatte, Colombo')
            ->assertSee('2.0 km away')
            ->assertSee('Move to higher ground now.');
    }

    public function test_unverified_or_closed_incidents_nearby_do_not_raise_the_alarm(): void
    {
        $user = $this->civilianAtHome();
        $this->flood(User::factory()->create(), IncidentStatus::Reported, 6.9100, 79.8530);
        $this->flood(User::factory()->create(), IncidentStatus::Closed, 6.9120, 79.8530);

        $this->actingAs($user)->get('/dashboard')
            ->assertSee('No active emergencies near your home');
    }

    public function test_without_a_home_location_it_asks_for_one(): void
    {
        $user = User::factory()->create(); // factory users have no coordinates

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('Add your home location to see emergencies near you');
    }

    public function test_it_shows_the_nearest_shelter_and_hospital(): void
    {
        $user = $this->civilianAtHome();
        Facility::create(['type' => FacilityType::Shelter, 'name' => 'Near Shelter', 'district' => 'Colombo', 'latitude' => 6.9000, 'longitude' => 79.8600]);
        Facility::create(['type' => FacilityType::Shelter, 'name' => 'Far Shelter', 'district' => 'Colombo', 'latitude' => 6.9900, 'longitude' => 79.9000]);
        Facility::create(['type' => FacilityType::Hospital, 'name' => 'Test Hospital', 'district' => 'Colombo', 'latitude' => 6.9200, 'longitude' => 79.8650, 'phone' => '011 269 1111']);

        $this->actingAs($user)->get('/dashboard')
            ->assertSee('Near Shelter')
            ->assertDontSee('Far Shelter')
            ->assertSee('Test Hospital')
            ->assertSee('tel:0112691111', false);
    }

    public function test_emergency_numbers_are_tap_to_call(): void
    {
        $response = $this->actingAs($this->civilianAtHome())->get('/dashboard');

        foreach (['119', '110', '1990', '117'] as $number) {
            $response->assertSee('href="tel:'.$number.'"', false);
        }
    }

    public function test_my_reports_show_which_stage_they_are_at(): void
    {
        $user = $this->civilianAtHome();
        $this->flood($user, IncidentStatus::UnderInvestigation, 6.9150, 79.8525);

        $this->actingAs($user)->get('/dashboard')
            ->assertSee('Stage 2 of 6: Under Investigation')
            ->assertSee('1 sent, 1 still open');
    }

    public function test_a_rejected_report_shows_the_reason(): void
    {
        $user = $this->civilianAtHome();
        $this->flood($user, IncidentStatus::Rejected, 6.9150, 79.8525, ['rejection_reason' => 'Duplicate of an earlier report']);

        $this->actingAs($user)->get('/dashboard')
            ->assertSee('Not accepted: Duplicate of an earlier report');
    }
}
