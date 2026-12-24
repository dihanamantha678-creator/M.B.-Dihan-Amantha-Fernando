<?php

namespace Database\Seeders;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\TeamStatus;
use App\Models\Alert;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sample incidents with a full, valid history:
 *  - 220 past incidents over the last 12 months (for the dashboard C10 and reports C12)
 *  - 9 live incidents at different stages (for the demo)
 * Every incident moves through IncidentStatus in an allowed order and is
 * routed, alerted and dispatched the same way the real system will do it.
 */
class IncidentSeeder extends Seeder
{
    private const DESCRIPTIONS = [
        'flood' => [
            'Water level rising fast on the main road',
            'Several houses flooded after heavy overnight rain',
            'Canal overflowing into nearby homes',
            'Road under knee-deep water, vehicles stuck',
            'Flood water entering the school premises',
        ],
        'landslide' => [
            'Earth slip blocking the road after heavy rain',
            'Cracks appearing on the slope behind houses',
            'Small landslide near the estate line rooms',
            'Rocks falling onto the road',
            'Mud flow damaged two houses',
        ],
        'fire' => [
            'Fire in a shop building, smoke spreading',
            'House fire, family evacuated',
            'Garbage dump fire with heavy smoke',
            'Fire in a warehouse near the main road',
            'Electrical fire in an apartment building',
        ],
        'storm' => [
            'Strong winds brought down trees on the road',
            'Roofs blown off several houses',
            'Power lines down after the storm',
            'Fallen tree blocking the railway line',
            'Lightning strike damaged a building',
        ],
        'industrial-accident' => [
            'Gas leak reported at a factory',
            'Chemical spill inside an industrial site',
            'Explosion heard at a factory, workers injured',
            'Boiler fire at a garment factory',
            'Toxic smoke from a factory chimney',
        ],
        'road-emergency' => [
            'Bus and lorry collision, several injured',
            'Motorcycle accident at the junction',
            'Multi-vehicle crash on the expressway',
            'Tanker overturned on the main road',
            'Pedestrian hit by a vehicle near the school',
        ],
    ];

    private const REJECTION_REASONS = [
        'Duplicate of an existing report',
        'Could not be confirmed by the local police',
        'Report did not describe a real emergency',
    ];

    /** How common each type is (higher = more often). */
    private const TYPE_WEIGHTS = [
        'flood' => 30, 'road-emergency' => 25, 'fire' => 15,
        'landslide' => 15, 'storm' => 10, 'industrial-accident' => 5,
    ];

    private const SEVERITY_WEIGHTS = [1 => 15, 2 => 30, 3 => 30, 4 => 17, 5 => 8];

    private const FLOOD_DISTRICTS = [
        'Colombo', 'Colombo', 'Gampaha', 'Gampaha', 'Kalutara', 'Ratnapura', 'Ratnapura',
        'Galle', 'Matara', 'Batticaloa', 'Ampara', 'Trincomalee', 'Puttalam',
    ];

    private const HILL_DISTRICTS = [
        'Ratnapura', 'Ratnapura', 'Kegalle', 'Kegalle', 'Badulla', 'Nuwara Eliya', 'Kandy', 'Matale', 'Kalutara',
    ];

    /** Minutes from verification to dispatch: fires and road emergencies get the fastest response. */
    private const DISPATCH_MINUTES = [
        'road-emergency' => [3, 20], 'fire' => [3, 25], 'industrial-accident' => [5, 30],
        'flood' => [10, 90], 'landslide' => [15, 120], 'storm' => [15, 120],
    ];

    private const EVACUATION_TYPES = ['flood', 'landslide', 'industrial-accident'];

    private Collection $types;

    private Collection $teams;

    /** @var array<int, int> */
    private array $civilians = [];

    /** @var array<int, int> department_id => officer user id */
    private array $deptOfficers = [];

    /** @var array<int, int> teams already on an ongoing incident */
    private array $busyTeamIds = [];

    private int $govOfficer;

    public function run(): void
    {
        $this->types = DisasterType::with('departments')->get()->keyBy('slug');
        $this->teams = ResponseTeam::all();
        $this->civilians = User::where('role', Role::Civilian)->pluck('user_id')->all();
        $this->deptOfficers = User::where('role', Role::DepartmentOfficer)->pluck('user_id', 'department_id')->all();
        $this->govOfficer = User::where('role', Role::GovernmentOfficer)->value('user_id');

        $centres = config('dmeas.districts');
        $districts = array_keys($centres);

        // 1. History: 220 incidents over the last 12 months.
        //    The first 25 cover every district once (NFR-12); the rest follow real risk patterns.
        for ($i = 0; $i < 220; $i++) {
            $slug = (string) $this->weighted(self::TYPE_WEIGHTS);
            $district = $i < count($districts) ? $districts[$i] : $this->districtFor($slug, $districts);
            [$lat, $lng] = $centres[$district];

            $this->createIncident(
                slug: $slug,
                district: $district,
                lat: $lat + $this->jitter(0.06),
                lng: $lng + $this->jitter(0.06),
                reportedAt: now()->subMinutes(random_int(60 * 24 * 3, 60 * 24 * 365)),
                stopAt: random_int(1, 100) <= 8 ? IncidentStatus::Rejected : IncidentStatus::Closed,
            );
        }

        // 2. Live incidents for the demo. [type, district, lat, lng, severity, location note, current stage, minutes ago, reporter]
        $demoCivilian = User::where('email', 'civilian@dmeas.test')->value('user_id');
        $live = [
            ['flood', 'Colombo', 6.9333, 79.8889, 4, 'Near the Kolonnawa canal', IncidentStatus::AreaEvacuated, 360, null],
            ['fire', 'Colombo', 6.9366, 79.8500, 3, 'Pettah market, 2nd Cross Street', IncidentStatus::ResponseDispatched, 90, null],
            ['road-emergency', 'Colombo', 6.8930, 79.8560, 2, 'Galle Road, Bambalapitiya', IncidentStatus::UnderControl, 180, null],
            ['storm', 'Colombo', 6.8510, 79.8650, 2, 'Dehiwala junction', IncidentStatus::UnderInvestigation, 60, null],
            ['landslide', 'Kandy', 7.2800, 80.6200, 4, 'Hillside behind the Peradeniya road', IncidentStatus::ResponseDispatched, 240, null],
            ['flood', 'Colombo', 6.9100, 79.8530, 3, 'Kollupitiya, near the railway line', IncidentStatus::UnderInvestigation, 40, $demoCivilian],
            // Still waiting in the verification queue (C04).
            ['fire', 'Colombo', 6.8740, 79.8600, 3, 'Wellawatte, Marine Drive', IncidentStatus::Reported, 15, $demoCivilian],
            ['road-emergency', 'Colombo', 6.9147, 79.8778, 2, 'Borella junction', IncidentStatus::Reported, 10, null],
            ['flood', 'Gampaha', 6.9553, 79.9220, 3, 'Kelaniya, near the river bank', IncidentStatus::Reported, 25, null],
        ];

        foreach ($live as [$slug, $district, $lat, $lng, $severity, $note, $stopAt, $minutesAgo, $reporterId]) {
            $this->createIncident(
                slug: $slug,
                district: $district,
                lat: $lat,
                lng: $lng,
                reportedAt: now()->subMinutes($minutesAgo),
                stopAt: $stopAt,
                severity: $severity,
                note: $note,
                reporterId: $reporterId,
                cap: now()->subMinute(),
            );
        }

        $this->markBusyTeams();
    }

    /**
     * Create one incident and walk it through the stages until $stopAt.
     * $cap stops any step from landing in the future (used for live incidents).
     */
    private function createIncident(
        string $slug,
        string $district,
        float $lat,
        float $lng,
        Carbon $reportedAt,
        IncidentStatus $stopAt,
        ?int $severity = null,
        ?string $note = null,
        ?int $reporterId = null,
        ?Carbon $cap = null,
    ): void {
        $type = $this->types[$slug];
        $reporterId ??= $this->civilians[array_rand($this->civilians)];

        $incident = Incident::forceCreate([
            'reported_by' => $reporterId,
            'disaster_type_id' => $type->id,
            'severity' => $severity ?? (int) $this->weighted(self::SEVERITY_WEIGHTS),
            'description' => self::DESCRIPTIONS[$slug][array_rand(self::DESCRIPTIONS[$slug])],
            'latitude' => round($lat, 7),
            'longitude' => round($lng, 7),
            'district' => $district,
            'location_note' => $note,
            'status' => IncidentStatus::Reported,
            'created_at' => $reportedAt,
            'updated_at' => $reportedAt,
        ]);
        $this->history($incident->id, null, IncidentStatus::Reported, $reporterId, $reportedAt);

        if ($stopAt === IncidentStatus::Reported) {
            return;
        }

        // Verification by the government officer (FR-17).
        $time = $this->later($reportedAt, 5, 40, $cap);

        if ($stopAt === IncidentStatus::Rejected) {
            $this->moveTo($incident, IncidentStatus::Rejected, $this->govOfficer, $time, [
                'verified_by' => $this->govOfficer,
                'verified_at' => $time,
                'rejection_reason' => self::REJECTION_REASONS[array_rand(self::REJECTION_REASONS)],
            ]);

            return;
        }

        $this->moveTo($incident, IncidentStatus::UnderInvestigation, $this->govOfficer, $time, [
            'verified_by' => $this->govOfficer,
            'verified_at' => $time,
        ]);

        // Automatic routing to departments (FR-31) and the nearby alert (FR-20).
        $departmentIds = $type->departments->pluck('id')->all();
        foreach ($departmentIds as $departmentId) {
            DB::table('department_incident')->insert([
                'department_id' => $departmentId, 'incident_id' => $incident->id,
                'created_at' => $time, 'updated_at' => $time,
            ]);
        }

        Alert::forceCreate([
            'incident_id' => $incident->id,
            'sent_by' => $this->govOfficer,
            'radius_km' => $type->alert_radius_km,
            'message' => "{$type->name} reported in {$district}".($note ? " ({$note})" : '').'.',
            'safety_instructions' => $type->safety_instructions,
            'recipients_count' => random_int(3, 250),
            'created_at' => $time,
            'updated_at' => $time,
        ]);

        if ($stopAt === IncidentStatus::UnderInvestigation) {
            return;
        }

        // Dispatch the nearest team from one or two routed departments (FR-35, FR-36).
        [$min, $max] = self::DISPATCH_MINUTES[$slug];
        $time = $this->later($time, $min, $max, $cap);
        $ongoing = $stopAt !== IncidentStatus::Closed;
        $dispatchIds = [];
        $officer = null;

        $chosen = collect($departmentIds)->shuffle()->take(random_int(1, min(2, count($departmentIds))));
        foreach ($chosen as $departmentId) {
            $team = $this->nearestTeam($departmentId, $lat, $lng, excludeBusy: $ongoing);
            if (! $team) {
                continue;
            }

            $dispatcher = $this->deptOfficers[$departmentId] ?? $this->govOfficer;
            $officer ??= $dispatcher;
            $dispatchIds[] = DB::table('dispatches')->insertGetId([
                'incident_id' => $incident->id,
                'response_team_id' => $team->id,
                'dispatched_by' => $dispatcher,
                'dispatched_at' => $time,
                'completed_at' => null,
                'created_at' => $time,
                'updated_at' => $time,
            ]);

            if ($ongoing) {
                $this->busyTeamIds[] = $team->id;
            }
        }

        $officer ??= $this->govOfficer;
        $this->moveTo($incident, IncidentStatus::ResponseDispatched, $officer, $time);

        if ($stopAt === IncidentStatus::ResponseDispatched) {
            return;
        }

        // Area Evacuated is optional (FR-41): always for the live demo flood, sometimes for history.
        $evacuate = $stopAt === IncidentStatus::AreaEvacuated
            || ($stopAt === IncidentStatus::Closed && in_array($slug, self::EVACUATION_TYPES, true) && random_int(0, 1) === 1);

        if ($evacuate) {
            $time = $this->later($time, 30, 180, $cap);
            $this->moveTo($incident, IncidentStatus::AreaEvacuated, $officer, $time);

            if ($stopAt === IncidentStatus::AreaEvacuated) {
                return;
            }
        }

        $time = $this->later($time, 60, 360, $cap);
        $this->moveTo($incident, IncidentStatus::UnderControl, $officer, $time);

        if ($stopAt === IncidentStatus::UnderControl) {
            return;
        }

        $time = $this->later($time, 120, 2880, $cap);
        $this->moveTo($incident, IncidentStatus::Closed, $officer, $time, ['closed_at' => $time]);
        DB::table('dispatches')->whereIn('dispatch_id', $dispatchIds)->update(['completed_at' => $time, 'updated_at' => $time]);
    }

    /** Change the stage and record it in the history, like the real app will (FR-43). */
    private function moveTo(Incident $incident, IncidentStatus $to, int $userId, Carbon $time, array $extra = []): void
    {
        $from = $incident->status;
        $incident->forceFill(['status' => $to, 'updated_at' => $time] + $extra)->save();
        $this->history($incident->id, $from, $to, $userId, $time);
    }

    private function history(int $incidentId, ?IncidentStatus $from, IncidentStatus $to, int $userId, Carbon $time): void
    {
        DB::table('status_updates')->insert([
            'incident_id' => $incidentId,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'updated_by' => $userId,
            'note' => null,
            'created_at' => $time,
        ]);
    }

    private function nearestTeam(int $departmentId, float $lat, float $lng, bool $excludeBusy): ?ResponseTeam
    {
        return $this->teams
            ->where('department_id', $departmentId)
            ->reject(fn (ResponseTeam $team) => $excludeBusy && in_array($team->id, $this->busyTeamIds, true))
            ->sortBy(fn (ResponseTeam $team) => ((float) $team->latitude - $lat) ** 2 + ((float) $team->longitude - $lng) ** 2)
            ->first();
    }

    /** Teams on a live incident are busy and parked near it (FR-36, FR-48). */
    private function markBusyTeams(): void
    {
        $ongoing = DB::table('dispatches')
            ->join('incidents', 'incidents.incident_id', '=', 'dispatches.incident_id')
            ->whereNull('dispatches.completed_at')
            ->select('dispatches.response_team_id', 'incidents.latitude', 'incidents.longitude')
            ->get();

        foreach ($ongoing as $row) {
            ResponseTeam::whereKey($row->response_team_id)->update([
                'status' => TeamStatus::Busy->value,
                'latitude' => round((float) $row->latitude + 0.002, 7),
                'longitude' => round((float) $row->longitude + 0.002, 7),
                'location_updated_at' => now(),
            ]);
        }
    }

    private function districtFor(string $slug, array $allDistricts): string
    {
        return match ($slug) {
            'flood' => self::FLOOD_DISTRICTS[array_rand(self::FLOOD_DISTRICTS)],
            'landslide' => self::HILL_DISTRICTS[array_rand(self::HILL_DISTRICTS)],
            default => random_int(1, 100) <= 45
                ? ['Colombo', 'Gampaha', 'Kandy', 'Kalutara', 'Kurunegala'][random_int(0, 4)]
                : $allDistricts[array_rand($allDistricts)],
        };
    }

    /** A time between $min and $max minutes after $from, never later than $cap. */
    private function later(Carbon $from, int $min, int $max, ?Carbon $cap): Carbon
    {
        $time = $from->copy()->addMinutes(random_int($min, $max));

        if ($cap && $time->greaterThan($cap)) {
            return $cap->greaterThan($from) ? $cap->copy() : $from->copy();
        }

        return $time;
    }

    /** Pick a key at random, where bigger weights come up more often. */
    private function weighted(array $weights): int|string
    {
        $pick = random_int(1, array_sum($weights));

        foreach ($weights as $key => $weight) {
            $pick -= $weight;
            if ($pick <= 0) {
                return $key;
            }
        }

        return array_key_first($weights);
    }

    private function jitter(float $spread): float
    {
        return (mt_rand() / mt_getrandmax() * 2 - 1) * $spread;
    }
}
