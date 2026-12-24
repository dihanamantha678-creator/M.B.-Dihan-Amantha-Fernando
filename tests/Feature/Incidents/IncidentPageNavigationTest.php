<?php

namespace Tests\Feature\Incidents;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The incident page marks the navbar link and back link that fit the viewer:
 * "My reports" for the reporter, "Incidents" for a department officer,
 * "Verification" for a government officer checking a new report.
 */
class IncidentPageNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class]);
    }

    private function fireOfficer(): User
    {
        return User::factory()->create([
            'role' => Role::DepartmentOfficer,
            'department_id' => Department::where('code', 'FIRE')->value('department_id'),
        ]);
    }

    /** A verified fire incident, sent to Fire, Health and Police. */
    private function routedFire(IncidentStatus $status = IncidentStatus::UnderInvestigation): Incident
    {
        $incident = Incident::factory()->verified()->create([
            'disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id'),
        ]);
        $incident->routeToDepartments();
        $incident->update(['status' => $status]);

        return $incident;
    }

    /** The navbar link marked as the current page points at $url, and only that one is marked. */
    private function assertCurrentNav(TestResponse $response, string $url): void
    {
        // Only the main menu (the side rail): a page can mark its own tabs too (the department list does).
        $page = $response->getContent();
        $start = strpos($page, '<nav class="app-rail');
        $html = substr($page, $start, strpos($page, '</nav>', $start) - $start);

        $this->assertSame(1, substr_count($html, 'aria-current="page"'), 'exactly one link is marked');
        $this->assertMatchesRegularExpression(
            '/<a[^>]*href="'.preg_quote($url, '/').'"[^>]*aria-current="page"/', $html);
    }

    /** The back link above the title goes to $url and says $label. */
    private function assertBackLink(TestResponse $response, string $url, string $label): void
    {
        $this->assertMatchesRegularExpression(
            '/<a href="'.preg_quote($url, '/').'" class="back-link">\s*<i[^>]*><\/i>\s*'.preg_quote($label, '/').'\s*<\/a>/',
            $response->getContent());
    }

    public function test_a_department_officer_sees_it_as_one_of_their_incidents(): void
    {
        $incident = $this->routedFire();

        $response = $this->actingAs($this->fireOfficer())->get("/reports/{$incident->id}")->assertOk();

        $this->assertCurrentNav($response, route('department.incidents.index'));
        $this->assertBackLink($response, route('department.incidents.index'), 'Incidents');
    }

    public function test_the_back_link_returns_to_the_tab_the_incident_is_on(): void
    {
        $officer = $this->fireOfficer();

        $responding = $this->routedFire(IncidentStatus::ResponseDispatched);
        $this->assertBackLink($this->actingAs($officer)->get("/reports/{$responding->id}"),
            route('department.incidents.index', ['show' => 'responding']), 'Incidents');

        $closed = $this->routedFire(IncidentStatus::Closed);
        $this->assertBackLink($this->actingAs($officer)->get("/reports/{$closed->id}"),
            route('department.incidents.index', ['show' => 'closed']), 'Incidents');
    }

    public function test_an_officer_whose_department_it_was_not_sent_to_goes_back_to_the_dashboard(): void
    {
        $incident = $this->routedFire(); // sent to Fire, Health and Police, not DMC
        $dmcOfficer = User::factory()->create([
            'role' => Role::DepartmentOfficer,
            'department_id' => Department::where('code', 'DMC')->value('department_id'),
        ]);

        $response = $this->actingAs($dmcOfficer)->get("/reports/{$incident->id}")->assertOk();

        $this->assertCurrentNav($response, route('dashboard'));
        $this->assertBackLink($response, route('dashboard'), 'Dashboard');
    }

    public function test_a_government_officer_checking_a_new_report_sees_the_verification_queue(): void
    {
        $incident = Incident::factory()->create(); // still Reported
        $govOfficer = User::factory()->create(['role' => Role::GovernmentOfficer]);

        $response = $this->actingAs($govOfficer)->get("/reports/{$incident->id}")->assertOk();

        $this->assertCurrentNav($response, route('verification.index'));
        $this->assertBackLink($response, route('verification.index'), 'Verification');
    }

    public function test_the_reporter_sees_it_as_one_of_my_reports(): void
    {
        $incident = $this->routedFire();

        $response = $this->actingAs($incident->reporter)->get("/reports/{$incident->id}")->assertOk();

        $this->assertCurrentNav($response, route('incidents.index'));
        $this->assertBackLink($response, route('incidents.index'), 'My reports');
    }

    public function test_the_list_pages_still_mark_their_own_link(): void
    {
        $officer = $this->fireOfficer();

        $this->assertCurrentNav($this->actingAs($officer)->get('/reports'), route('incidents.index'));
        $this->assertCurrentNav($this->actingAs($officer)->get('/department/incidents'), route('department.incidents.index'));
        $this->assertCurrentNav($this->actingAs($officer)->get('/dashboard'), route('dashboard'));
    }
}
