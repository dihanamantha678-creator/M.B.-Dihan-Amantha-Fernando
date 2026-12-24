<?php

namespace Tests\Feature\History;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The searchable incident history (FR-57): who can open it, and that each filter narrows the list. */
class IncidentHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    /** @var array<string, Incident> */
    private array $incidents;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00');

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class]);
        $this->officer = User::factory()->create([
            'role' => Role::DepartmentOfficer,
            'department_id' => Department::where('code', 'FIRE')->value('department_id'),
        ]);

        // Four incidents that differ in date, type, district, stage and words.
        $this->incidents = [
            'canal' => $this->incident('flood', 'Colombo', IncidentStatus::Closed, '2026-11-05 09:00', 'Kolonnawa canal'),
            'market' => $this->incident('fire', 'Colombo', IncidentStatus::ResponseDispatched, '2026-12-10 14:00', 'Pettah market'),
            'bridge' => $this->incident('flood', 'Gampaha', IncidentStatus::UnderInvestigation, '2026-12-20 08:30', 'Ja-Ela bridge'),
            'road' => $this->incident('landslide', 'Kandy', IncidentStatus::Rejected, '2026-10-01 17:45', 'Peradeniya road', 'Mud on the road after heavy rain'),
        ];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function incident(string $type, string $district, IncidentStatus $status, string $reported, string $place, string $description = 'Water and damage nearby'): Incident
    {
        return Incident::factory()->create([
            'disaster_type_id' => DisasterType::where('slug', $type)->value('disaster_type_id'),
            'district' => $district,
            'status' => $status,
            'location_note' => $place,
            'description' => $description,
            'created_at' => $reported,
        ]);
    }

    /** The report numbers the page lists for these filters, in order. */
    private function listed(array $filters = []): array
    {
        $paginator = null;
        $this->actingAs($this->officer)->get(route('history.index', $filters))
            ->assertOk()
            ->assertViewHas('incidents', function (LengthAwarePaginator $page) use (&$paginator) {
                $paginator = $page;

                return true;
            });

        return $paginator->pluck('id')->all();
    }

    /** @param  array<int, string>  $names */
    private function ids(array $names): array
    {
        return array_map(fn (string $name) => $this->incidents[$name]->id, $names);
    }

    public function test_officers_can_open_the_history_and_nobody_else_can(): void
    {
        foreach ([Role::DepartmentOfficer, Role::GovernmentOfficer, Role::Admin] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/history')->assertOk();
        }
        foreach ([Role::Civilian, Role::Responder] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/history')->assertForbidden();
        }

        auth()->logout();
        $this->get('/history')->assertRedirect('/login');
    }

    public function test_it_lists_every_incident_newest_first(): void
    {
        $this->assertSame($this->ids(['bridge', 'market', 'canal', 'road']), $this->listed());

        $this->actingAs($this->officer)->get('/history')
            ->assertSee('4 incidents')
            ->assertSee('Pettah market, Colombo')
            ->assertSee('Disaster Resolved / Closed')
            ->assertSee(route('incidents.show', $this->incidents['market']), false);
    }

    public function test_each_filter_narrows_the_list(): void
    {
        $flood = DisasterType::where('slug', 'flood')->value('disaster_type_id');

        $this->assertSame($this->ids(['bridge', 'market']), $this->listed(['from' => '2026-12-01']));
        $this->assertSame($this->ids(['canal', 'road']), $this->listed(['to' => '2026-11-30']));
        $this->assertSame($this->ids(['market', 'canal']), $this->listed(['from' => '2026-11-01', 'to' => '2026-12-10']));
        $this->assertSame($this->ids(['bridge', 'canal']), $this->listed(['type' => $flood]));
        $this->assertSame($this->ids(['market', 'canal']), $this->listed(['district' => 'Colombo']));
        $this->assertSame($this->ids(['canal']), $this->listed(['status' => 'closed']));
        $this->assertSame($this->ids(['market']), $this->listed(['q' => 'pettah']));
        $this->assertSame($this->ids(['road']), $this->listed(['q' => 'mud']));
        $this->assertSame($this->ids(['road']), $this->listed(['q' => '#'.$this->incidents['road']->id]));

        // Together, the filters narrow it further.
        $this->assertSame($this->ids(['canal']), $this->listed(['type' => $flood, 'district' => 'Colombo']));
        $this->assertSame([], $this->listed(['type' => $flood, 'district' => 'Kandy']));
    }

    public function test_the_to_date_includes_the_whole_day(): void
    {
        // Reported at 2 pm on 10 December: "to 10 December" still finds it.
        $this->assertContains($this->incidents['market']->id, $this->listed(['to' => '2026-12-10']));
        $this->assertNotContains($this->incidents['market']->id, $this->listed(['to' => '2026-12-09']));
    }

    public function test_a_percent_sign_is_searched_as_itself(): void
    {
        $this->assertSame([], $this->listed(['q' => '%']));
    }

    public function test_a_bad_filter_is_explained_and_the_others_still_apply(): void
    {
        $flood = DisasterType::where('slug', 'flood')->value('disaster_type_id');

        $this->actingAs($this->officer)->get(route('history.index', ['type' => $flood, 'district' => 'Atlantis']))
            ->assertOk()
            ->assertSee('Choose a district from the list.');
        $this->assertSame($this->ids(['bridge', 'canal']), $this->listed(['type' => $flood, 'district' => 'Atlantis']));

        $this->actingAs($this->officer)->get(route('history.index', ['from' => '2026-12-10', 'to' => '2026-12-01']))
            ->assertSee('To must be the same day as From or later.');

        $this->actingAs($this->officer)->get(route('history.index', ['status' => 'lost', 'from' => 'yesterday']))
            ->assertSee('Choose a stage from the list.')
            ->assertSee('Choose a real date in From.');
    }

    public function test_the_filters_stay_on_every_page_and_on_the_download_links(): void
    {
        Incident::factory()->count(30)->create(['district' => 'Galle', 'created_at' => '2026-12-01 10:00']);

        $this->actingAs($this->officer)->get(route('history.index', ['district' => 'Galle']))
            ->assertSee('30 incidents')
            ->assertSee('district=Galle&amp;page=2', false)
            ->assertSee(route('history.csv', ['district' => 'Galle']), false)
            ->assertSee(route('history.pdf', ['district' => 'Galle']), false);

        $this->assertCount(5, $this->listed(['district' => 'Galle', 'page' => 2]));
    }

    public function test_the_menu_has_history_for_officers_only(): void
    {
        $this->actingAs($this->officer)->get('/dashboard')->assertSee(route('history.index'), false);
        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))->get('/dashboard')->assertSee(route('history.index'), false);
        $this->actingAs(User::factory()->create(['role' => Role::Civilian]))->get('/dashboard')->assertDontSee(route('history.index'), false);
    }

    public function test_closing_an_incident_records_when_it_closed(): void
    {
        $incident = Incident::factory()->create(['status' => IncidentStatus::UnderControl]);

        $incident->moveTo(IncidentStatus::Closed, User::factory()->create(['role' => Role::GovernmentOfficer]));

        $this->assertTrue($incident->fresh()->closed_at->equalTo(now()));
    }
}
