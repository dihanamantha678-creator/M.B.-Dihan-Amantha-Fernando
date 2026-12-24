<?php

namespace App\Http\Controllers;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\Severity;
use App\Enums\TeamStatus;
use App\Models\DisasterType;
use App\Models\EvacuationRoute;
use App\Models\Facility;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use App\Support\Directions;
use App\Support\Distance;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The GIS map (C09). 8.1: active incidents as dots coloured by severity (FR-45), each with a
 * circle the size of its alert radius (FR-46). 8.2: shelters and hospitals with their own icons
 * and details (FR-47), and evacuation routes as lines (FR-50). Everyone sees those.
 * 8.3: response teams for officers (FR-48), and the whole map kept up to date live.
 * 8.4: filters by disaster type, severity and stage (FR-51), applied in the browser.
 *
 * What each person may see:
 *  - everyone: verified incidents that are still being handled
 *  - government officers and admins also: reports still waiting to be verified, drawn grey,
 *    because they are the ones who check them (and an unchecked report may be false)
 * The map never shows who reported something, their phone or their description: other people's
 * reports can hold personal details. It shows the type, place, severity, stage and time only.
 */
class MapController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $facilities = $this->facilitiesFor($user);
        $routes = $this->loadRoutes();
        $incidents = $this->incidentsFor($user, $routes);

        return view('map.index', [
            'incidents' => $incidents,
            'facilities' => $facilities,
            'routes' => $this->routes($routes, $incidents),
            'teams' => $this->teamsFor($user),
            'seesTeams' => $user->seesTeamsOnMap(),
            // The list under the map: the closest few to the person's home, if they saved one.
            'nearestPlaces' => $user->hasCoordinates() ? $facilities->sortBy('distance_km')->take(6)->values() : collect(),
            'severities' => Severity::cases(),
            // The filter bar's choices (FR-51). The browser does the filtering, without a reload.
            'filterTypes' => DisasterType::orderBy('name')->get()
                ->map(fn (DisasterType $type) => ['value' => (string) $type->id, 'label' => $type->name]),
            'filterSeverities' => collect(Severity::cases())
                ->map(fn (Severity $severity) => ['value' => (string) $severity->value, 'label' => $severity->value.' '.$severity->label(), 'colour' => $severity->colour()]),
            'filterStages' => collect($this->stagesFor($user))
                ->map(fn (IncidentStatus $status) => ['value' => $status->value, 'label' => $status === IncidentStatus::Reported ? 'Waiting to be verified' : $status->label()]),
            'home' => $user->hasCoordinates() ? ['lat' => (float) $user->latitude, 'lng' => (float) $user->longitude] : null,
            'seesWaiting' => $this->seesWaiting($user),
        ]);
    }

    /** The same data as JSON, so the map can refresh without reloading the page (8.3, 8.4). */
    public function data(Request $request): JsonResponse
    {
        $routes = $this->loadRoutes();
        $incidents = $this->incidentsFor($request->user(), $routes);

        return response()->json([
            'incidents' => $incidents,
            'facilities' => $this->facilitiesFor($request->user()),
            'routes' => $this->routes($routes, $incidents),
            'teams' => $this->teamsFor($request->user()),
        ]);
    }

    private function seesWaiting(User $user): bool
    {
        return in_array($user->role, [Role::GovernmentOfficer, Role::Admin], true);
    }

    /**
     * The stages of incidents a person sees on the map: verified ones still being handled,
     * plus those waiting to be verified for government officers and admins.
     *
     * @return array<int, IncidentStatus>
     */
    private function stagesFor(User $user): array
    {
        return $this->seesWaiting($user) ? IncidentStatus::activeCases() : IncidentStatus::beingHandledCases();
    }

    /**
     * @param  EloquentCollection<int, EvacuationRoute>  $routes
     * @return Collection<int, array<string, mixed>>
     */
    private function incidentsFor(User $user, EloquentCollection $routes): Collection
    {
        return Incident::with('disasterType')
            ->whereIn('status', $this->stagesFor($user))
            ->orderByDesc('severity')
            ->latest()
            ->get()
            ->map(fn (Incident $incident) => [
                'id' => $incident->id,
                'type' => $incident->disasterType->name,
                'type_id' => $incident->disaster_type_id,
                'place' => $incident->placeName(),
                'lat' => (float) $incident->latitude,
                'lng' => (float) $incident->longitude,
                'severity' => $incident->severity->value,
                'severity_label' => $incident->severity->label(),
                'colour' => $incident->severity->colour(),
                'status' => $incident->status->value,
                'status_label' => $incident->status->label(),
                'verified' => $incident->status !== IncidentStatus::Reported,
                'radius_m' => (int) round((float) $incident->disasterType->alert_radius_km * 1000),
                'reported' => $incident->created_at->diffForHumans(),
                // A link only for people who may open the report: officers, and the person who sent it.
                'url' => $user->can('view', $incident) ? route('incidents.show', $incident) : null,
                // The way out for the people inside the circle, if a route passes through it (FR-50).
                'route' => $this->routeLink($incident->nearestEvacuationRoute($routes)),
            ]);
    }

    /**
     * Shelters and hospitals (FR-47). Distance and directions start from the person's home,
     * like the "Nearest help" box on their dashboard; with no home saved, Google Maps asks.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function facilitiesFor(User $user): Collection
    {
        $home = $user->hasCoordinates() ? [(float) $user->latitude, (float) $user->longitude] : [null, null];

        return Facility::with('department')->orderBy('type')->orderBy('name')->get()->map(function (Facility $place) use ($home) {
            $lat = (float) $place->latitude;
            $lng = (float) $place->longitude;
            $km = $home[0] !== null ? Distance::km($home[0], $home[1], $lat, $lng) : null;

            return [
                'id' => $place->id,
                'type' => $place->type->value,
                'type_label' => $place->type->label(),
                'name' => $place->name,
                'district' => $place->district,
                'address' => $place->address,
                'department' => $place->department?->name,
                'lat' => $lat,
                'lng' => $lng,
                'capacity' => $place->capacity,
                'phone' => $place->phone,
                'phone_link' => $place->phone ? 'tel:'.preg_replace('/[^\d+]/', '', $place->phone) : null,
                'distance_km' => $km !== null ? round($km, 1) : null,
                // The same words as the dashboard's "Nearest help": "400 m", "5.0 km".
                'distance_text' => $km !== null ? Distance::text($km) : null,
                'directions_url' => Directions::url($lat, $lng, $home[0], $home[1]),
            ];
        });
    }

    /**
     * Evacuation routes (FR-50). Each path runs from the danger side to the safe side, so the
     * map marks its last point with a flag.
     *
     * Routes are a fixed plan, so they are always on the map. A route is "in use" while a
     * verified, active emergency's alert area reaches it: the people who were alerted may need
     * it. When that emergency closes it leaves the map, and the route goes back to normal by
     * itself. Waiting reports don't count, the same as for alerts (FR-20).
     *
     * @param  EloquentCollection<int, EvacuationRoute>  $routes
     * @param  Collection<int, array<string, mixed>>  $incidents  what this person sees on the map
     * @return Collection<int, array<string, mixed>>
     */
    private function routes(EloquentCollection $routes, Collection $incidents): Collection
    {
        return $routes->map(function (EvacuationRoute $route) use ($incidents) {
            $inUseFor = $incidents
                ->filter(fn (array $incident) => $incident['verified']
                    && $route->distanceKmFrom($incident['lat'], $incident['lng']) <= $incident['radius_m'] / 1000)
                ->map(fn (array $incident) => ['id' => $incident['id'], 'type' => $incident['type'], 'place' => $incident['place']])
                ->values();

            return [
                'id' => $route->id,
                'name' => $route->name,
                'district' => $route->district,
                'description' => $route->description,
                'department' => $route->department?->name,
                'ends_at' => $route->destination?->name,
                'length_text' => Distance::text($route->lengthKm()),
                'in_use' => $inUseFor->isNotEmpty(),
                'in_use_for' => $inUseFor,
                'path' => collect($route->path)->map(fn (array $point) => [(float) $point[0], (float) $point[1]])->values(),
            ];
        })
            // Routes in use first, so the list under the map starts with the ones that matter now.
            ->sortByDesc('in_use')
            ->values();
    }

    /**
     * Response teams (FR-48): every team for officers and admins, a responder's own team for a
     * responder, none for civilians. A team with no saved location is listed but not drawn.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function teamsFor(User $user): Collection
    {
        if (! $user->seesTeamsOnMap()) {
            return collect();
        }

        return ResponseTeam::with(['department', 'currentDispatch.incident.disasterType'])
            ->when($user->role === Role::Responder, fn ($query) => $query->whereKey($user->response_team_id))
            ->orderBy('name')
            ->get()
            ->map(function (ResponseTeam $team) use ($user) {
                $job = $team->currentDispatch?->incident;

                return [
                    'id' => $team->id,
                    'name' => $team->name,
                    'department' => $team->department->name,
                    'status' => $team->status->value,
                    'status_label' => $team->status->label(),
                    'busy' => $team->status === TeamStatus::Busy,
                    'lat' => $team->latitude !== null ? (float) $team->latitude : null,
                    'lng' => $team->longitude !== null ? (float) $team->longitude : null,
                    'updated' => $team->location_updated_at?->diffForHumans(),
                    // Where a busy team is working, with a link for people who may open that report.
                    'job' => $job === null ? null : [
                        'id' => $job->id,
                        'type' => $job->disasterType->name,
                        'place' => $job->placeName(),
                        'url' => $user->can('view', $job) ? route('incidents.show', $job) : null,
                    ],
                ];
            });
    }

    /**
     * The routes, loaded once per request: the route list and every incident's nearest route use them.
     *
     * @return EloquentCollection<int, EvacuationRoute>
     */
    private function loadRoutes(): EloquentCollection
    {
        return EvacuationRoute::with(['department', 'destination'])->orderBy('district')->orderBy('name')->get();
    }

    /**
     * What an incident shows about its nearest route: enough for a line of text and a
     * "Show route" button.
     *
     * @param  array{route: EvacuationRoute, km: float}|null  $nearest
     * @return array{id: int, name: string, distance_text: string}|null
     */
    private function routeLink(?array $nearest): ?array
    {
        return $nearest === null ? null : [
            'id' => $nearest['route']->id,
            'name' => $nearest['route']->name,
            'distance_text' => Distance::text($nearest['km']),
        ];
    }
}
