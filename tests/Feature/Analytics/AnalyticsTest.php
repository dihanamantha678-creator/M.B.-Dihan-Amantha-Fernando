<?php

namespace Tests\Feature\Analytics;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\Severity;
use App\Enums\TeamStatus;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Dispatch;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AnalyticsHistorySeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\ResponseTeamSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Analytics page (C10, FR-52 to FR-56). Each number is checked against an answer worked
 * out by hand from the rows the test creates. The clock is fixed, so times are exact.
 */
class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $now;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class]);
        $this->now = CarbonImmutable::parse('2026-12-15 12:00');
        $this->travelTo($this->now);
        $this->officer = User::factory()->create(['role' => Role::GovernmentOfficer]);
    }

    /** An incident reported at a given time, with the "Reported" row in its history. */
    private function incident(string $type, string $district, CarbonImmutable $at, array $attributes = []): Incident
    {
        $this->travelTo($at);
        $incident = Incident::factory()->create([
            'disaster_type_id' => DisasterType::where('slug', $type)->value('disaster_type_id'),
            'district' => $district,
            'severity' => Severity::Moderate,
            'status' => IncidentStatus::Closed,
            ...$attributes,
        ]);
        $incident->statusUpdates()->create(['from_status' => null, 'to_status' => IncidentStatus::Reported, 'updated_by' => $incident->reported_by]);
        $this->travelTo($this->now);

        return $incident;
    }

    /** The history row for "Emergency Response Dispatched", written by $by at $at. */
    private function dispatchedAt(Incident $incident, CarbonImmutable $at, User $by): void
    {
        $this->travelTo($at);
        $incident->statusUpdates()->create(['from_status' => IncidentStatus::UnderInvestigation, 'to_status' => IncidentStatus::ResponseDispatched, 'updated_by' => $by->id]);
        $this->travelTo($this->now);
    }

    private function team(string $department, string $name): ResponseTeam
    {
        return ResponseTeam::create(['department_id' => Department::where('code', $department)->value('department_id'), 'name' => $name, 'status' => TeamStatus::Available]);
    }

    private function departmentOfficer(string $department): User
    {
        return User::factory()->create(['role' => Role::DepartmentOfficer, 'department_id' => Department::where('code', $department)->value('department_id')]);
    }

    public function test_only_government_officers_and_admins_can_open_it(): void
    {
        $this->get('/analytics')->assertRedirect('/login');

        foreach ([Role::Civilian, Role::Responder, Role::DepartmentOfficer] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/analytics')->assertForbidden();
        }

        $this->actingAs($this->officer)->get('/analytics')->assertOk()->assertSee('Analytics');
        $this->actingAs(User::factory()->create(['role' => Role::Admin]))->get('/analytics')->assertOk();

        // The way in: the navbar for officers and admins, not for civilians.
        $this->actingAs($this->officer)->get('/dashboard')->assertSee(route('analytics.index'));
        $this->actingAs(User::factory()->create())->get('/dashboard')->assertDontSee(route('analytics.index'));
    }

    public function test_counts_by_type_and_district_match_the_database(): void
    {
        $day = $this->now->subDays(5);
        $this->incident('fire', 'Galle', $day);
        $this->incident('fire', 'Galle', $day);
        $this->incident('fire', 'Galle', $day, ['severity' => Severity::Critical]);
        $this->incident('flood', 'Colombo', $day, ['severity' => Severity::Severe]);
        $this->incident('flood', 'Colombo', $day, ['severity' => Severity::Severe]);
        $this->incident('storm', 'Matara', $day);
        $this->incident('storm', 'Matara', $day);
        $this->incident('flood', 'Kandy', $day, ['status' => IncidentStatus::Rejected]); // a false alarm: not counted
        $this->incident('fire', 'Kandy', $this->now->subYears(2)); // outside the last 12 months

        $page = $this->actingAs($this->officer)->get('/analytics')->assertOk();

        $this->assertSame(7, $page->viewData('total'));
        $types = $page->viewData('byType')->pluck('count', 'label');
        $this->assertSame(3, $types['Fire']);
        $this->assertSame(2, $types['Flood']);
        $this->assertSame(2, $types['Storm']);
        $this->assertSame(0, $types['Landslide']); // listed, as none
        $this->assertSame(7, $types->sum());

        // FR-56: ranked by count; Colombo beats Matara on the tie because both of its are severe.
        $this->assertSame(
            [['rank' => 1, 'label' => 'Galle', 'count' => 3, 'severe' => 1], ['rank' => 2, 'label' => 'Colombo', 'count' => 2, 'severe' => 2], ['rank' => 3, 'label' => 'Matara', 'count' => 2, 'severe' => 0]],
            $page->viewData('districts')->all(),
        );
        $page->assertSeeInOrder(['High-risk districts', '1. Galle', '2. Colombo', '3. Matara']);

        // All time takes in the old fire in Kandy too; the last 30 days still has the seven.
        $all = $this->actingAs($this->officer)->get('/analytics?period=all');
        $this->assertSame(8, $all->viewData('total'));
        $this->assertSame(4, $all->viewData('byType')->pluck('count', 'label')['Fire']);
        $this->assertSame(7, $this->actingAs($this->officer)->get('/analytics?period=30d')->viewData('total'));
        // An unknown period falls back to the last 12 months.
        $this->assertSame('12m', $this->actingAs($this->officer)->get('/analytics?period=forever')->viewData('period'));
    }

    public function test_the_monthly_trend_always_covers_the_last_12_months(): void
    {
        $this->incident('flood', 'Colombo', CarbonImmutable::parse('2025-12-20 09:00')); // 13 months back: left out
        $this->incident('flood', 'Colombo', CarbonImmutable::parse('2026-01-03 09:00'));
        $this->incident('fire', 'Galle', CarbonImmutable::parse('2026-12-01 09:00'));
        $this->incident('flood', 'Galle', CarbonImmutable::parse('2026-12-10 09:00'));

        // Even with "last 30 days" chosen, the trend shows 12 months.
        $months = $this->actingAs($this->officer)->get('/analytics?period=30d')->viewData('monthly');

        $this->assertCount(12, $months);
        $this->assertSame('2026-01', $months->first()['key']);
        $this->assertSame('2026-12', $months->last()['key']);
        $this->assertSame(1, $months->first()['count']);
        $this->assertSame(2, $months->last()['count']);
        $this->assertSame(['Fire' => 1, 'Flood' => 1], $months->last()['by_type']);
        $this->assertSame(3, $months->sum('count'));
    }

    public function test_the_time_to_send_a_team_comes_from_the_status_history(): void
    {
        $fireOfficer = $this->departmentOfficer('FIRE');
        $ambulance = $this->team('HEALTH', 'Ambulance Galle');
        $ten = $this->now->subDays(2)->setTime(10, 0);

        // Fire and Rescue: 90 and 30 minutes, so 1 hour on average.
        $this->dispatchedAt($this->incident('fire', 'Galle', $ten), $ten->addMinutes(90), $fireOfficer);
        $this->dispatchedAt($this->incident('fire', 'Galle', $ten), $ten->addMinutes(30), $fireOfficer);

        // Sent by a government officer (no department): it counts for the team's department.
        $flood = $this->incident('flood', 'Galle', $ten);
        Dispatch::create(['incident_id' => $flood->id, 'response_team_id' => $ambulance->id, 'dispatched_by' => $this->officer->id, 'dispatched_at' => $ten->addHours(2), 'completed_at' => $ten->addHours(3)]);
        $this->dispatchedAt($flood, $ten->addHours(2), $this->officer);

        // Never got a team: not part of the average.
        $this->incident('storm', 'Galle', $ten);

        $page = $this->actingAs($this->officer)->get('/analytics');
        $response = $page->viewData('response');

        $this->assertSame(
            [['label' => 'Fire and Rescue Services', 'minutes' => 60, 'count' => 2], ['label' => 'Hospitals and Ambulance Services', 'minutes' => 120, 'count' => 1]],
            $response['departments']->map(fn ($row) => [...$row, 'minutes' => (int) $row['minutes']])->all(),
        );
        $this->assertEquals(80, $response['average']); // (90 + 30 + 120) / 3
        $page->assertSee('Average for all: 1 h 20 min')->assertSee('1 h 20 min');
    }

    public function test_team_time_comes_from_the_dispatches_table(): void
    {
        $crew = $this->team('FIRE', 'Fire Crew Galle');
        $second = $this->team('FIRE', 'Fire Crew Matara');
        $big = $this->incident('fire', 'Galle', $this->now->subDays(3));
        $small = $this->incident('flood', 'Galle', $this->now->subDays(1), ['status' => IncidentStatus::ResponseDispatched]);
        $rejected = $this->incident('storm', 'Galle', $this->now->subDays(1), ['status' => IncidentStatus::Rejected]);
        $sent = $this->now->subDays(3);

        // Two teams on the big fire: 1 hour and 2 hours, both finished.
        Dispatch::create(['incident_id' => $big->id, 'response_team_id' => $crew->id, 'dispatched_at' => $sent, 'completed_at' => $sent->addHour()]);
        Dispatch::create(['incident_id' => $big->id, 'response_team_id' => $second->id, 'dispatched_at' => $sent, 'completed_at' => $sent->addHours(2)]);
        // One team still at the flood, sent 30 minutes ago: it counts up to now.
        Dispatch::create(['incident_id' => $small->id, 'response_team_id' => $crew->id, 'dispatched_at' => $this->now->subMinutes(30)]);
        // A rejected report's dispatch is left out.
        Dispatch::create(['incident_id' => $rejected->id, 'response_team_id' => $second->id, 'dispatched_at' => $sent, 'completed_at' => $sent->addHours(5)]);

        $page = $this->actingAs($this->officer)->get('/analytics');
        $resources = $page->viewData('resources');

        $this->assertSame(3, $resources['dispatches']);
        $this->assertSame(2, $resources['incidents']);
        $this->assertEquals(210, $resources['minutes']);
        $this->assertSame(1, $resources['still_working']);
        $this->assertSame([$big->id, $small->id], $resources['top']->pluck('incident.id')->all());
        $this->assertSame([2, 1], $resources['top']->pluck('teams')->all());

        $page->assertSee('3 teams sent to')
            ->assertSee('2 incidents')
            ->assertSee('1 still working: their time counts up to now.')
            ->assertSee('Still working')
            ->assertSeeInOrder(['Team time per incident', 'Fire in', '3 h', 'Flood in', '30 min']);
    }

    public function test_an_empty_system_says_so_instead_of_drawing_empty_charts(): void
    {
        $this->actingAs($this->officer)->get('/analytics')->assertOk()
            ->assertSee('No incidents in this period.')
            ->assertSee('No teams were sent in this period.')
            ->assertSee('None yet');
    }

    public function test_the_sample_history_fills_12_months_and_touches_nothing_else(): void
    {
        $this->seed(ResponseTeamSeeder::class);
        $mine = $this->incident('fire', 'Galle', $this->now->subDays(1), ['status' => IncidentStatus::UnderInvestigation]);

        $this->seed(AnalyticsHistorySeeder::class);
        $sample = Incident::whereHas('reporter', fn ($query) => $query->where('email', AnalyticsHistorySeeder::REPORTER_EMAIL));
        $count = $sample->count();

        // Run again: the same history replaces itself, it doesn't double.
        $this->seed(AnalyticsHistorySeeder::class);
        $this->assertSame($count, $sample->count());
        $this->assertGreaterThan(90, $count);

        // All finished at least 4 days ago: nothing on the live map, no team left busy, no alerts.
        $this->assertSame(0, (clone $sample)->whereNotIn('status', [IncidentStatus::Closed, IncidentStatus::Rejected])->count());
        $this->assertSame(0, (clone $sample)->where('created_at', '>', $this->now->subDays(4))->count());
        $this->assertSame(0, Dispatch::whereNull('completed_at')->count());
        $this->assertSame(0, ResponseTeam::where('status', TeamStatus::Busy)->count());
        $this->assertDatabaseCount('alerts', 0);
        $this->assertFalse(User::where('email', AnalyticsHistorySeeder::REPORTER_EMAIL)->value('is_active'));

        // The real report is still there, and the charts have something in most months.
        $this->assertModelExists($mine);
        $page = $this->actingAs($this->officer)->get('/analytics')->assertOk();
        $this->assertGreaterThanOrEqual(10, $page->viewData('monthly')->where('count', '>', 0)->count());
        $this->assertGreaterThan(0, $page->viewData('response')['count']);
        $this->assertGreaterThan(0, $page->viewData('resources')['dispatches']);
    }

    public function test_the_sample_history_adds_nothing_where_there_is_history_already(): void
    {
        $this->seed(ResponseTeamSeeder::class);
        foreach (range(1, 50) as $day) {
            $this->incident('flood', 'Colombo', $this->now->subDays(30 + $day));
        }

        $this->seed(AnalyticsHistorySeeder::class);

        $this->assertSame(50, Incident::count());
    }
}
