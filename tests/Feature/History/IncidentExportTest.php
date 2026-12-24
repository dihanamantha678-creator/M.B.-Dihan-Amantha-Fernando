<?php

namespace Tests\Feature\History;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use App\Support\IncidentCsv;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\ResponseTeamSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** Downloading the incident history as CSV (FR-58) and PDF (FR-59): exactly the filtered rows. */
class IncidentExportTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private int $flood;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00');

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class, ResponseTeamSeeder::class]);
        $this->officer = User::factory()->create(['role' => Role::GovernmentOfficer, 'name' => 'Nimal Jayawardena']);
        $this->flood = DisasterType::where('slug', 'flood')->value('disaster_type_id');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function incident(string $type, string $district, string $reported, array $attributes = []): Incident
    {
        return Incident::factory()->create([
            'disaster_type_id' => DisasterType::where('slug', $type)->value('disaster_type_id'),
            'district' => $district,
            'created_at' => $reported,
            ...$attributes,
        ]);
    }

    /** The CSV's rows as arrays, without the byte order mark; the first row is the headings. */
    private function csvRows(string $query = ''): array
    {
        $response = $this->actingAs($this->officer)->get('/history/export.csv'.$query);
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=dmeas-incidents-2026-12-23-1000.csv', $response->headers->get('Content-Disposition'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $lines = array_filter(preg_split('/\r?\n(?=(?:[^"]*"[^"]*")*[^"]*$)/', substr($content, 3)));

        return array_map(fn (string $line) => str_getcsv($line, escape: ''), array_values($lines));
    }

    public function test_the_csv_holds_exactly_the_filtered_rows(): void
    {
        $canal = $this->incident('flood', 'Colombo', '2026-11-05 09:00', ['location_note' => 'Kolonnawa canal']);
        $this->incident('fire', 'Colombo', '2026-12-10 14:00');
        $bridge = $this->incident('flood', 'Gampaha', '2026-12-20 08:30', ['location_note' => 'Ja-Ela bridge']);

        $rows = $this->csvRows('?type='.$this->flood);

        $this->assertSame(IncidentCsv::HEADINGS, $rows[0]);
        $this->assertSame([(string) $bridge->id, (string) $canal->id], array_column(array_slice($rows, 1), 0));
        $this->assertSame(['Flood', 'Gampaha', 'Ja-Ela bridge'], [$rows[1][2], $rows[1][6], $rows[1][7]]);

        // No filter: every incident.
        $this->assertCount(4, $this->csvRows());
    }

    public function test_the_csv_has_the_departments_first_team_and_closing_time(): void
    {
        $incident = $this->incident('flood', 'Colombo', '2026-12-22 08:00', ['severity' => 4]);
        $incident->routeToDepartments();
        Carbon::setTestNow('2026-12-22 08:40');
        $incident->update(['status' => IncidentStatus::UnderInvestigation, 'verified_at' => now()]);
        $incident->dispatchTeams([ResponseTeam::where('name', 'Colombo MC Disaster Unit')->value('response_team_id')], $this->officer);
        Carbon::setTestNow('2026-12-23 10:00');

        $row = array_combine(IncidentCsv::HEADINGS, $this->csvRows()[1]);

        $this->assertSame('2026-12-22 08:00', $row['Reported at']);
        $this->assertSame(['4', 'Severe'], [$row['Severity'], $row['Severity level']]);
        $this->assertSame('Emergency Response Dispatched', $row['Stage']);
        $this->assertSame('2026-12-22 08:40', $row['Verified at']);
        $this->assertSame('2026-12-22 08:40', $row['First team sent at']);
        $this->assertSame('', $row['Closed at']);
        $this->assertSame('Disaster Management Centre; Hospitals and Ambulance Services; Local Government Authorities; Police Department', $row['Departments']);
    }

    public function test_the_csv_leaves_out_who_reported_and_cannot_carry_a_formula(): void
    {
        $reporter = User::factory()->create(['name' => 'Kasun Jayasinghe', 'phone' => '0755274021']);
        $this->incident('flood', 'Colombo', '2026-12-22 08:00', [
            'reported_by' => $reporter->id,
            'location_note' => '=HYPERLINK("http://bad.example","Click")',
            'description' => '+94 77 123 4567 called about the water',
        ]);

        $content = $this->actingAs($this->officer)->get('/history/export.csv')->streamedContent();
        $row = array_combine(IncidentCsv::HEADINGS, $this->csvRows()[1]);

        $this->assertStringNotContainsString('Kasun Jayasinghe', $content);
        $this->assertStringNotContainsString('0755274021', $content);
        $this->assertSame("'=HYPERLINK(\"http://bad.example\",\"Click\")", $row['Place']);
        $this->assertSame("'+94 77 123 4567 called about the water", $row['Description']);
    }

    public function test_the_pdf_holds_exactly_the_filtered_rows(): void
    {
        $canal = $this->incident('flood', 'Colombo', '2026-11-05 09:00');
        $this->incident('fire', 'Colombo', '2026-12-10 14:00');
        $bridge = $this->incident('flood', 'Gampaha', '2026-12-20 08:30');

        // Catch what the PDF is drawn from: the PDF itself is compressed, so its text can't be read here.
        $data = null;
        View::composer('history.pdf', function ($view) use (&$data) {
            $data = $view->getData();
        });

        $response = $this->actingAs($this->officer)->get('/history/export.pdf?type='.$this->flood);

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('dmeas-incidents-2026-12-23-1000.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame([$bridge->id, $canal->id], $data['incidents']->pluck('id')->all());
        $this->assertSame('Flood', $data['filters']);
        $this->assertSame(2, $data['byStage']['Reported']);
    }

    public function test_the_pdf_names_the_filters_and_who_made_it_but_not_who_reported(): void
    {
        $reporter = User::factory()->create(['name' => 'Kasun Jayasinghe']);
        $this->incident('flood', 'Colombo', '2026-12-22 08:00', ['reported_by' => $reporter->id, 'location_note' => 'Kolonnawa canal']);

        $data = null;
        View::composer('history.pdf', function ($view) use (&$data) {
            $data = $view->getData();
        });
        $this->actingAs($this->officer)->get('/history/export.pdf?district=Colombo&from=2026-12-01')->assertOk();

        $html = view('history.pdf', $data)->render();
        $this->assertStringContainsString('Colombo, from 1 Dec 2026', $html);
        $this->assertStringContainsString('Kolonnawa canal, Colombo', $html);
        $this->assertStringContainsString('Made by Nimal Jayawardena (Government Officer) on 23 Dec 2026, 10:00 AM', $html);
        $this->assertStringNotContainsString('Kasun Jayasinghe', $html);
    }

    public function test_a_pdf_over_the_limit_is_refused_with_advice(): void
    {
        config(['dmeas.history.pdf_max_rows' => 2]);
        Incident::factory()->count(3)->create();

        $this->actingAs($this->officer)->get('/history/export.pdf?district=Colombo')
            ->assertRedirect(route('history.index', ['district' => 'Colombo']))
            ->assertSessionHas('error', 'These filters match 3 incidents, and a PDF can hold up to 2. Narrow the filters, for example to fewer months, or download the CSV, which has no limit.');
    }

    public function test_every_download_is_logged_with_its_filters(): void
    {
        $this->incident('flood', 'Colombo', '2026-12-22 08:00');
        $this->incident('flood', 'Kandy', '2026-12-22 09:00');

        $this->actingAs($this->officer)->get('/history/export.csv?type='.$this->flood)->streamedContent();
        $this->actingAs($this->officer)->get('/history/export.pdf?type='.$this->flood.'&district=Kandy');

        $this->assertDatabaseHas('activity_logs', ['user_id' => $this->officer->id, 'action' => 'history.exported', 'description' => 'Exported 2 incidents as CSV (Flood)']);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $this->officer->id, 'action' => 'history.exported', 'description' => 'Exported 1 incident as PDF (Flood, Kandy)']);
    }

    public function test_only_officers_can_download(): void
    {
        foreach ([Role::Civilian, Role::Responder] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/history/export.csv')->assertForbidden();
            $this->actingAs($user)->get('/history/export.pdf')->assertForbidden();
        }

        $departmentOfficer = User::factory()->create(['role' => Role::DepartmentOfficer, 'department_id' => Department::value('department_id')]);
        $this->actingAs($departmentOfficer)->get('/history/export.csv')->assertOk();
    }

    public function test_a_download_with_a_bad_filter_goes_back_to_the_page_instead(): void
    {
        $this->actingAs($this->officer)->get('/history/export.csv?district=Atlantis')
            ->assertRedirect(route('history.index', ['district' => 'Atlantis']));
        $this->actingAs($this->officer)->get('/history/export.pdf?status=lost')
            ->assertRedirect(route('history.index', ['status' => 'lost']));
    }
}
