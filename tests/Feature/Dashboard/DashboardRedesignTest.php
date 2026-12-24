<?php

namespace Tests\Feature\Dashboard;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\TeamStatus;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use App\Support\Greeting;
use App\Support\Initials;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Part 11: the redesigned dashboards. The new parts must show the same numbers as the database:
 * the 7-day chart, open incidents by stage, users by role, the latest alerts and the admin tools.
 */
class DashboardRedesignTest extends TestCase
{
    use RefreshDatabase;

    private User $govOfficer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class]);
        $this->govOfficer = User::factory()->create(['role' => Role::GovernmentOfficer, 'name' => 'Nimal Jayawardena']);
    }

    private function reportedOn(Carbon $when, string $type = 'flood'): Incident
    {
        return Incident::factory()->create([
            'disaster_type_id' => DisasterType::where('slug', $type)->value('disaster_type_id'),
            'created_at' => $when,
        ]);
    }

    /** The sentence a screen reader hears for one bar of the chart. */
    private function day(Carbon $date, int $count, string $what = 'report'): string
    {
        return $date->format('l j F').': '.$count.' '.Str::plural($what, $count);
    }

    public function test_the_chart_counts_the_reports_of_each_of_the_last_7_days(): void
    {
        $this->reportedOn(now());
        $this->reportedOn(now());
        $this->reportedOn(now()->subDays(3));
        $this->reportedOn(now()->subDays(8)); // too old for the chart

        $this->actingAs($this->govOfficer)->get('/dashboard')->assertOk()
            ->assertSee('Reports this week')
            ->assertSee('Today, '.$this->day(now(), 2), false)
            ->assertSee($this->day(now()->subDays(3), 1), false)
            ->assertSee($this->day(now()->subDays(1), 0), false)
            ->assertDontSee(now()->subDays(8)->format('l j F').':', false)
            ->assertSee('3 <span>in 7 days</span>', false);
    }

    public function test_open_incidents_are_counted_by_stage(): void
    {
        Incident::factory()->verified()->count(2)->create();
        Incident::factory()->create(['status' => IncidentStatus::AreaEvacuated, 'verified_at' => now()]);
        Incident::factory()->create(['status' => IncidentStatus::Closed, 'verified_at' => now()]); // not open

        $html = $this->actingAs($this->govOfficer)->get('/dashboard')->assertOk()->getContent();

        $row = fn (IncidentStatus $stage, int $count) => '/<span class="meter-name">'.preg_quote($stage->label(), '/')
            .'<\/span>\s*<span class="meter-count">'.$count.'<\/span>/';
        $this->assertMatchesRegularExpression($row(IncidentStatus::UnderInvestigation, 2), $html);
        $this->assertMatchesRegularExpression($row(IncidentStatus::AreaEvacuated, 1), $html);
        $this->assertMatchesRegularExpression($row(IncidentStatus::ResponseDispatched, 0), $html);
        $this->assertStringNotContainsString('<span class="meter-name">'.IncidentStatus::Closed->label(), $html);
    }

    public function test_the_hero_greets_the_officer_and_says_what_is_waiting(): void
    {
        Incident::factory()->count(2)->create(); // reported, waiting for verification

        $this->actingAs($this->govOfficer)->get('/dashboard')->assertOk()
            ->assertSee(Greeting::text().', Nimal Jayawardena')
            ->assertSee('Government officer dashboard. 2 reports are waiting for you to check.')
            ->assertSee('<span class="user-avatar" aria-hidden="true">NJ</span>', false);
    }

    public function test_the_latest_alerts_show_the_four_newest_and_mark_the_unread_ones(): void
    {
        foreach (range(1, 5) as $i) {
            $this->govOfficer->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'announcement',
                'data' => ['title' => "Announcement number {$i}"],
                'read_at' => $i === 4 ? now() : null,
                'created_at' => now()->subMinutes(10 - $i),
            ]);
        }

        $html = $this->actingAs($this->govOfficer)->get('/dashboard')->assertOk()
            ->assertSee('data-live-part="latest-alerts"', false)
            ->assertSee('Announcement number 5')
            ->assertSee('Announcement number 2')
            ->assertDontSee('Announcement number 1')
            ->getContent();

        $this->assertMatchesRegularExpression('/Announcement number 5\s*<span class="badge text-bg-dark">New<\/span>/', $html);
        $this->assertDoesNotMatchRegularExpression('/Announcement number 4\s*<span class="badge text-bg-dark">New<\/span>/', $html);
    }

    public function test_a_department_chart_counts_only_incidents_sent_to_that_department(): void
    {
        $fireOfficer = User::factory()->create([
            'role' => Role::DepartmentOfficer,
            'department_id' => Department::where('code', 'FIRE')->value('department_id'),
        ]);
        $fire = $this->reportedOn(now(), 'fire');
        $fire->routeToDepartments(); // Fire, Health and Police
        $this->reportedOn(now(), 'flood'); // not routed, so not Fire's

        $this->actingAs($fireOfficer)->get('/dashboard')->assertOk()
            ->assertSee('Incidents sent to your department')
            ->assertSee('Today, '.$this->day(now(), 1, 'incident'), false)
            ->assertSee('data-live-part="week"', false);
    }

    public function test_the_admin_sees_users_by_role_and_a_tile_for_each_tool(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        User::factory()->count(3)->create(['role' => Role::Civilian]);

        $response = $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSee('Administrator dashboard.')
            ->assertSee('Admin tools');

        $this->assertMatchesRegularExpression(
            '/<span class="meter-name">'.preg_quote(Role::Civilian->label(), '/').'<\/span>\s*<span class="meter-count">3<\/span>/',
            $response->getContent());
        foreach (['admin.users.index', 'admin.departments.index', 'admin.disaster-types.edit', 'admin.sms.index', 'admin.places.index', 'admin.routing.edit'] as $route) {
            $response->assertSee('href="'.route($route).'" class="tool-tile', false);
        }
    }

    public function test_every_role_gets_the_hero_and_the_side_rail(): void
    {
        foreach (Role::cases() as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'department_id' => $role === Role::DepartmentOfficer ? Department::where('code', 'POLICE')->value('department_id') : null,
            ]);

            $this->actingAs($user)->get('/dashboard')->assertOk()
                ->assertSee('<section class="hero" aria-labelledby="hero-title">', false)
                ->assertSee('<nav class="app-rail', false)
                ->assertSee('href="#main" class="skip-link', false);
        }
    }

    public function test_the_greeting_follows_the_time_of_day(): void
    {
        $this->assertSame('Good morning', Greeting::text(Carbon::parse('2026-12-23 08:15')));
        $this->assertSame('Good afternoon', Greeting::text(Carbon::parse('2026-12-23 12:00')));
        $this->assertSame('Good evening', Greeting::text(Carbon::parse('2026-12-23 19:30')));
    }

    public function test_initials_skip_titles_dots_and_brackets(): void
    {
        $this->assertSame('NJ', Initials::of('Nimal Jayawardena'));
        $this->assertSame('DA', Initials::of('Dr. Anoma Wickramasinghe'));
        $this->assertSame('IA', Initials::of('Iman Abishek (FRS Department Officer)'));
        $this->assertSame('K', Initials::of('Kamal'));
    }

    /** The ring in the top band: its number and the words under it. */
    private function assertRing(string $html, int $percent, string $word, string $caption): void
    {
        $this->assertStringContainsString('<span class="hero-ring-number">'.$percent.'%</span>', $html);
        $this->assertStringContainsString('<span class="hero-ring-word">'.$word.'</span>', $html);
        $this->assertStringContainsString('<span class="visually-hidden">'.$percent.'% '.$word.': </span>', $html);
        $this->assertMatchesRegularExpression('/<\/span>\s*'.preg_quote($caption, '/').'\s*<\/figcaption>/', $html);
    }

    public function test_the_government_ring_shows_how_many_of_this_months_reports_are_checked(): void
    {
        Incident::factory()->verified()->count(3)->create();
        Incident::factory()->create(); // still waiting
        $this->reportedOn(now()->subMonthNoOverflow()->startOfMonth()); // last month: not counted

        $html = $this->actingAs($this->govOfficer)->get('/dashboard')->assertOk()->getContent();

        $this->assertRing($html, 75, 'checked', '3 of 4 reports this month');
    }

    public function test_a_department_ring_shows_how_many_open_incidents_have_a_team(): void
    {
        $fireOfficer = User::factory()->create([
            'role' => Role::DepartmentOfficer,
            'department_id' => Department::where('code', 'FIRE')->value('department_id'),
        ]);
        foreach ([IncidentStatus::UnderInvestigation, IncidentStatus::ResponseDispatched, IncidentStatus::AreaEvacuated] as $stage) {
            $fire = Incident::factory()->verified()->create(['disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id')]);
            $fire->routeToDepartments();
            $fire->update(['status' => $stage]);
        }

        $html = $this->actingAs($fireOfficer)->get('/dashboard')->assertOk()
            ->assertSee('<div data-live-part="hero">', false) // refreshes live with the rest
            ->getContent();

        $this->assertRing($html, 67, 'have a team', '2 of 3 open incidents');
    }

    public function test_the_admin_ring_shows_how_many_teams_are_free(): void
    {
        $fire = Department::where('code', 'FIRE')->value('department_id');
        ResponseTeam::create(['department_id' => $fire, 'name' => 'Crew 1', 'status' => TeamStatus::Available]);
        ResponseTeam::create(['department_id' => $fire, 'name' => 'Crew 2', 'status' => TeamStatus::Available]);
        ResponseTeam::create(['department_id' => $fire, 'name' => 'Crew 3', 'status' => TeamStatus::Busy]);
        ResponseTeam::create(['department_id' => $fire, 'name' => 'Crew 4', 'status' => TeamStatus::Busy]);

        $html = $this->actingAs(User::factory()->create(['role' => Role::Admin]))->get('/dashboard')->assertOk()->getContent();

        $this->assertRing($html, 50, 'teams free', '2 of 4 teams can be sent now');
    }

    public function test_an_empty_ring_says_so_instead_of_showing_zero_percent(): void
    {
        $this->actingAs($this->govOfficer)->get('/dashboard')->assertOk()
            ->assertSee('<span class="hero-ring-number">–</span>', false)
            ->assertSee('No reports this month yet')
            ->assertDontSee('hero-ring-fill', false);
    }

    public function test_the_charts_are_drawn_at_their_real_size_without_animation(): void
    {
        $html = $this->actingAs($this->govOfficer)->get('/dashboard')->assertOk()->getContent();

        $this->assertStringNotContainsString('style="--i:', $html);
        $this->assertStringNotContainsString('--ring-length', $html);
    }

    /**
     * Moving between pages lagged with the first Part 11 look: a live blur (backdrop-filter) on every
     * card and a fixed page background made Chrome redraw large parts of the screen on each page
     * change and scroll step. This guard keeps them out of the stylesheet.
     */
    public function test_the_stylesheet_has_nothing_that_slows_page_changes(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringNotContainsString('backdrop-filter:', $css);
        $this->assertStringNotContainsString('background-attachment: fixed', $css);

        // Only the two older animations that signal real events stay: the warning icon when danger
        // is near (civilian dashboard) and the short ring when a panel updates live.
        preg_match_all('/@keyframes\s+([\w-]+)/', $css, $names);
        $this->assertSame(['dmeas-pulse', 'live-updated'], $names[1]);
    }
}
