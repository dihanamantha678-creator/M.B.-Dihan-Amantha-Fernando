<?php

namespace Database\Seeders;

use App\Enums\IncidentStatus;
use App\Enums\LocationSource;
use App\Enums\Role;
use App\Enums\Severity;
use App\Models\DisasterType;
use App\Models\Dispatch;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\StatusUpdate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * OPTIONAL sample history for the Analytics page (C10): about 110 finished incidents over the
 * last 12 months, so the charts have something to show. It is NOT part of DatabaseSeeder.
 *
 * A fresh "php artisan migrate --seed" already has history (IncidentSeeder makes 220 past
 * incidents). This one is for a database that was cleared and has none, where running the
 * main seeders again would wipe real accounts. Run it on purpose:
 *
 *     php artisan db:seed --class=AnalyticsHistorySeeder
 *
 * If the database already has history of its own, it adds nothing, so numbers never double.
 *
 * Everything it makes belongs to one account that can't log in, "Sample history", and every
 * description starts with "Sample history:", so the data is easy to spot. Running it again
 * replaces its own incidents and nothing else. It sends no alerts, and every incident is closed
 * at least four days ago, so nothing appears on the live map and no real team is made busy.
 *
 * The numbers follow Sri Lanka's seasons: the south-west monsoon (May to September) brings
 * floods and landslides to the west and south, the north-east monsoon (December to February)
 * to the east and north, the October-November rains to the hills, and the dry months (March
 * and April) bring more fires. The same random seed is used every time, so every run gives
 * the same charts.
 */
class AnalyticsHistorySeeder extends Seeder
{
    public const REPORTER_EMAIL = 'sample.history@dmeas.test';

    /** Incidents per month, January first. */
    private const PER_MONTH = [9, 7, 6, 6, 13, 15, 10, 8, 8, 11, 14, 10];

    /** How long after checking a report each department usually takes to send a team, in minutes. */
    private const SEND_MINUTES = ['FIRE' => [8, 45], 'POLICE' => [12, 60], 'HEALTH' => [15, 80], 'DMC' => [35, 170], 'LOCALGOV' => [60, 280]];

    /** Per season: how likely each disaster type is, and where it happens. */
    private const SEASONS = [
        'south-west monsoon' => [
            'months' => [5, 6, 7, 8, 9],
            'types' => ['flood' => 35, 'landslide' => 20, 'storm' => 15, 'fire' => 10, 'road-emergency' => 15, 'industrial-accident' => 5],
            'districts' => ['Colombo', 'Gampaha', 'Kalutara', 'Galle', 'Matara', 'Ratnapura', 'Kegalle'],
        ],
        'north-east monsoon' => [
            'months' => [12, 1, 2],
            'types' => ['flood' => 35, 'storm' => 15, 'landslide' => 10, 'fire' => 15, 'road-emergency' => 20, 'industrial-accident' => 5],
            'districts' => ['Batticaloa', 'Ampara', 'Trincomalee', 'Jaffna', 'Mullaitivu', 'Polonnaruwa', 'Badulla'],
        ],
        'inter-monsoon rains' => [
            'months' => [10, 11],
            'types' => ['flood' => 30, 'landslide' => 25, 'storm' => 20, 'fire' => 5, 'road-emergency' => 15, 'industrial-accident' => 5],
            'districts' => ['Colombo', 'Kandy', 'Badulla', 'Nuwara Eliya', 'Ratnapura', 'Kalutara', 'Kegalle'],
        ],
        'dry season' => [
            'months' => [3, 4],
            'types' => ['fire' => 35, 'road-emergency' => 25, 'industrial-accident' => 15, 'storm' => 10, 'flood' => 10, 'landslide' => 5],
            'districts' => ['Colombo', 'Gampaha', 'Kurunegala', 'Anuradhapura', 'Puttalam', 'Hambantota', 'Monaragala'],
        ],
    ];

    /** Severity 1 to 5: most incidents are moderate or serious. */
    private const SEVERITY_WEIGHTS = [1 => 10, 2 => 30, 3 => 35, 4 => 18, 5 => 7];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('The sample history is for demos only, not for a live system.');

            return;
        }

        $types = DisasterType::with('departments')->get()->keyBy('slug');
        $teams = ResponseTeam::with('department')->get()->groupBy('department_id');
        if ($types->isEmpty() || $teams->isEmpty()) {
            $this->command?->error('Run the main seeders first: the sample history needs disaster types, departments and teams.');

            return;
        }

        // A database that already has history (such as IncidentSeeder's) needs none from here.
        $ownHistory = Incident::where('created_at', '<', CarbonImmutable::now()->subDays(30))
            ->whereDoesntHave('reporter', fn ($query) => $query->where('email', self::REPORTER_EMAIL))
            ->count();
        if ($ownHistory >= 50) {
            $this->command?->warn("This database already has {$ownHistory} past incidents of its own, so no sample history was added.");

            return;
        }

        mt_srand(2026); // the same "random" history every time

        $reporter = User::firstOrCreate(['email' => self::REPORTER_EMAIL], [
            'name' => 'Sample history',
            'password' => Str::random(40),
            'role' => Role::Civilian,
            'is_active' => false, // nobody can log in as it
        ]);
        $governmentOfficer = User::where('role', Role::GovernmentOfficer)->where('is_active', true)->first();
        $departmentOfficers = User::where('role', Role::DepartmentOfficer)->where('is_active', true)->get()->groupBy('department_id')->map->first();

        // Replace this seeder's own incidents from an earlier run. Their history, dispatches and
        // routing go with them (cascade); nobody else's data is touched.
        Incident::where('reported_by', $reporter->id)->delete();

        $start = CarbonImmutable::now()->startOfMonth()->subMonths(11);
        $latest = CarbonImmutable::now()->subDays(4); // so every incident is finished before today
        $made = 0;

        for ($step = 0; $step < 12; $step++) {
            $month = $start->addMonths($step);

            for ($i = 0; $i < self::PER_MONTH[$month->month - 1]; $i++) {
                $reportedAt = $month->addDays(mt_rand(0, $month->daysInMonth - 1))->setTime(mt_rand(6, 21), mt_rand(0, 59));
                if ($reportedAt->greaterThan($latest)) {
                    continue;
                }

                $this->makeIncident($reportedAt, $types, $teams, $reporter, $governmentOfficer, $departmentOfficers);
                $made++;
            }
        }

        $this->command?->info("Sample history: {$made} finished incidents over the last 12 months.");
    }

    private function makeIncident(CarbonImmutable $reportedAt, Collection $types, Collection $teams, User $reporter, ?User $governmentOfficer, Collection $departmentOfficers): void
    {
        $season = collect(self::SEASONS)->first(fn (array $season) => in_array($reportedAt->month, $season['months'], true));
        $type = $types[$this->weighted($season['types'])] ?? $types->first();
        $district = $season['districts'][mt_rand(0, count($season['districts']) - 1)];
        [$lat, $lng] = config("dmeas.districts.{$district}");
        $severity = Severity::from($this->weighted(self::SEVERITY_WEIGHTS));
        $rejected = mt_rand(1, 100) <= 5; // a few false alarms

        $incident = Incident::forceCreate([
            'reported_by' => $reporter->id,
            'disaster_type_id' => $type->id,
            'severity' => $severity,
            'description' => "Sample history: {$type->name} reported in {$district}.",
            'latitude' => round($lat + mt_rand(-400, 400) / 10000, 7),
            'longitude' => round($lng + mt_rand(-400, 400) / 10000, 7),
            'district' => $district,
            'location_note' => 'Sample history',
            'location_source' => LocationSource::Typed,
            'status' => IncidentStatus::Reported,
            'created_at' => $reportedAt,
            'updated_at' => $reportedAt,
        ]);
        $this->history($incident, null, IncidentStatus::Reported, $reportedAt, $reporter);

        $checkedAt = $reportedAt->addMinutes(mt_rand(5, 40));

        if ($rejected) {
            $this->history($incident, IncidentStatus::Reported, IncidentStatus::Rejected, $checkedAt, $governmentOfficer);
            $incident->forceFill([
                'status' => IncidentStatus::Rejected,
                'rejection_reason' => 'Sample history: it could not be confirmed.',
                'updated_at' => $checkedAt,
            ])->save();

            return;
        }

        $this->history($incident, IncidentStatus::Reported, IncidentStatus::UnderInvestigation, $checkedAt, $governmentOfficer);
        $departments = $type->departments->filter(fn ($department) => $teams->has($department->id))->shuffle()->values();
        $incident->departments()->attach($type->departments->pluck('id'));

        // The first department sends the first team; serious incidents get help from a second one too.
        $sender = $departments->first();
        if ($sender === null) {
            return;
        }
        [$fastest, $slowest] = self::SEND_MINUTES[$sender->code] ?? [30, 120];
        $sentAt = $checkedAt->addMinutes(mt_rand($fastest, $slowest));
        $sentBy = $departmentOfficers[$sender->id] ?? $governmentOfficer;
        $helpers = $departments->take($severity->value >= Severity::Severe->value ? 2 : 1);

        $this->history($incident, IncidentStatus::UnderInvestigation, IncidentStatus::ResponseDispatched, $sentAt, $sentBy, 'Sample history: team sent.');

        $last = IncidentStatus::ResponseDispatched;
        if ($type->slug === 'flood' && $severity->value >= Severity::Severe->value) {
            $this->history($incident, $last, IncidentStatus::AreaEvacuated, $sentAt->addMinutes(mt_rand(30, 180)), $sentBy);
            $last = IncidentStatus::AreaEvacuated;
        }
        $controlledAt = $sentAt->addMinutes(mt_rand(120, 1200));
        $closedAt = $controlledAt->addMinutes(mt_rand(60, 1440));
        $this->history($incident, $last, IncidentStatus::UnderControl, $controlledAt, $sentBy);
        $this->history($incident, IncidentStatus::UnderControl, IncidentStatus::Closed, $closedAt, $sentBy);

        // The teams, finished before the incident was closed (FR-55 reads these).
        foreach ($helpers as $index => $department) {
            $team = $teams[$department->id][mt_rand(0, $teams[$department->id]->count() - 1)];
            $teamSentAt = $sentAt->addMinutes($index * mt_rand(10, 40));
            $teamDoneAt = $controlledAt->addMinutes(mt_rand(0, 120));
            Dispatch::forceCreate([
                'incident_id' => $incident->id,
                'response_team_id' => $team->id,
                'dispatched_by' => $departmentOfficers[$department->id]->id ?? $governmentOfficer?->id,
                'dispatched_at' => $teamSentAt,
                'completed_at' => $teamDoneAt,
                'created_at' => $teamSentAt,
                'updated_at' => $teamDoneAt,
            ]);
        }

        $incident->forceFill([
            'status' => IncidentStatus::Closed,
            'verified_by' => $governmentOfficer?->id,
            'verified_at' => $checkedAt,
            'closed_at' => $closedAt,
            'updated_at' => $closedAt,
        ])->save();
    }

    private function history(Incident $incident, ?IncidentStatus $from, IncidentStatus $to, CarbonImmutable $at, ?User $by, ?string $note = null): void
    {
        StatusUpdate::forceCreate([
            'incident_id' => $incident->id,
            'from_status' => $from,
            'to_status' => $to,
            'updated_by' => $by?->id,
            'note' => $note,
            'created_at' => $at,
        ]);
    }

    /** Picks a key at random, where each key's chance is its weight. */
    private function weighted(array $weights): string|int
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $key;
            }
        }

        return array_key_first($weights);
    }
}
