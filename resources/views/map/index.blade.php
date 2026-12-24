@extends('layouts.app')

@section('title', 'Map')

@section('content')
    <header class="mb-3">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
            <h1 class="page-title mb-1">Map</h1>
            @if (auth()->user()->isAdmin())
                <a href="{{ route('admin.places.index') }}" class="btn btn-sm btn-outline-dark">
                    <i class="bi bi-pencil-square" aria-hidden="true"></i> Manage shelters, hospitals and routes
                </a>
            @endif
        </div>
        <p class="text-muted mb-0">
            Active emergencies, coloured by severity: each circle is the area its alert reaches.
            Shelters, hospitals and evacuation routes show where to go.
            @if ($seesTeams) Trucks are response teams. @endif
            The map updates by itself. Click anything for details.
        </p>
    </header>

    {{-- Filters (FR-51): they hide and show emergencies on the map and in the list, without a reload. --}}
    <form class="map-filters" data-map-filters aria-label="Filter the emergencies" onsubmit="return false">
        <span class="map-filters-label">Show</span>
        @include('map.partials.filter', ['name' => 'type', 'label' => 'Type', 'options' => $filterTypes])
        @include('map.partials.filter', ['name' => 'severity', 'label' => 'Severity', 'options' => $filterSeverities])
        @include('map.partials.filter', ['name' => 'stage', 'label' => 'Stage', 'options' => $filterStages])
        <button type="button" class="btn btn-sm btn-link" data-map-filter-clear hidden>Show everything</button>
        <p class="map-filters-count small text-muted mb-0" data-map-filter-count aria-live="polite"></p>
    </form>

    {{-- The map itself is drawn by resources/js/map.js from the JSON below (C09). --}}
    <div id="dmeas-map" class="dmeas-map mb-2" role="region" aria-label="Map of active emergencies, shelters, hospitals and evacuation routes{{ $seesTeams ? ', and response teams' : '' }}"
         data-map-data="{{ route('map.data') }}"
         data-map-teams="{{ $seesTeams ? '1' : '0' }}"
         @if ($home) data-home-lat="{{ $home['lat'] }}" data-home-lng="{{ $home['lng'] }}" @endif></div>
    <script type="application/json" id="map-incidents">@json($incidents)</script>
    <script type="application/json" id="map-teams">@json($teams)</script>
    <script type="application/json" id="map-facilities">@json($facilities)</script>
    <script type="application/json" id="map-routes">@json($routes)</script>

    {{-- Map key: what each colour and shape means. --}}
    <ul class="map-legend list-unstyled mb-4" aria-label="Map key">
        @foreach ($severities as $severity)
            <li><span class="map-swatch" style="background-color: {{ $severity->colour() }}" aria-hidden="true"></span>{{ $severity->value }} {{ $severity->label() }}</li>
        @endforeach
        @if ($seesWaiting)
            <li><span class="map-swatch is-waiting" aria-hidden="true"></span>Waiting to be verified</li>
        @endif
        <li><span class="map-place is-shelter is-key" aria-hidden="true"><i class="bi bi-house-heart-fill"></i></span>Shelter</li>
        <li><span class="map-place is-hospital is-key" aria-hidden="true"><i class="bi bi-hospital-fill"></i></span>Hospital</li>
        <li><span class="map-route-key" aria-hidden="true"></span>Evacuation route <i class="bi bi-flag-fill map-flag-key" aria-hidden="true"></i> safe end</li>
        <li><span class="map-route-key is-in-use" aria-hidden="true"></span>Route in use now</li>
        @if ($seesTeams)
            <li><span class="map-team is-available is-key" aria-hidden="true"><i class="bi bi-truck"></i></span>Team available</li>
            <li><span class="map-team is-busy is-key" aria-hidden="true"><i class="bi bi-truck"></i></span>Team busy</li>
        @endif
        @if ($home)
            <li><i class="bi bi-house-door-fill" aria-hidden="true"></i> Your home</li>
        @endif
    </ul>

    {{-- The lists refresh themselves when the map changes (8.3): resources/js/live.js, part 6.
         The map above refreshes itself from /map/data (resources/js/map.js). --}}
    <div class="row g-4" data-live-refresh="map{{ $seesTeams ? ' map.teams' : '' }}" data-live-events="map.changed">
        <div class="col-lg-7">
            {{-- The same incidents as a list: readable without the map, by screen readers, and on small screens. --}}
            <section class="panel" aria-labelledby="map-list-title" data-live-part="incidents">
                <h2 id="map-list-title" class="panel-title">Active emergencies ({{ $incidents->count() }})</h2>

                @if ($incidents->isEmpty())
                    <p class="text-muted mb-0">There are no active emergencies right now.</p>
                @else
                    <p class="text-muted" data-map-filter-empty hidden>
                        No emergencies match these filters.
                        <button type="button" class="btn btn-link p-0 align-baseline" data-map-filter-clear>Show everything</button>
                    </p>
                    <ul class="list-unstyled mb-0 map-list">
                        @foreach ($incidents as $incident)
                            {{-- The filters (FR-51) read these, to hide this row with its marker. --}}
                            <li data-map-incident data-type="{{ $incident['type_id'] }}" data-severity="{{ $incident['severity'] }}" data-status="{{ $incident['status'] }}">
                                <span class="map-swatch @unless ($incident['verified']) is-waiting @endunless"
                                      style="background-color: {{ $incident['verified'] ? $incident['colour'] : '' }}" aria-hidden="true"></span>
                                <div class="map-list-text">
                                    <strong>{{ $incident['type'] }}</strong> in {{ $incident['place'] }}
                                    <span class="d-block small text-muted">
                                        Severity {{ $incident['severity'] }}: {{ $incident['severity_label'] }}.
                                        {{ $incident['verified'] ? $incident['status_label'] : 'Waiting to be verified' }}.
                                        Reported {{ $incident['reported'] }}.
                                    </span>
                                    @if ($incident['route'])
                                        <span class="d-block small">
                                            <i class="bi bi-signpost-split" aria-hidden="true"></i>
                                            Nearest evacuation route: {{ $incident['route']['name'] }}, {{ $incident['route']['distance_text'] }} away.
                                        </span>
                                    @endif
                                </div>
                                <div class="map-list-actions">
                                    <button type="button" class="btn btn-sm btn-outline-dark" data-map-focus="incident-{{ $incident['id'] }}">
                                        <i class="bi bi-geo-alt" aria-hidden="true"></i> Show on map
                                    </button>
                                    @if ($incident['route'])
                                        <button type="button" class="btn btn-sm btn-outline-dark" data-map-focus="route-{{ $incident['route']['id'] }}">
                                            <i class="bi bi-signpost-split" aria-hidden="true"></i> Show route
                                        </button>
                                    @endif
                                    @if ($incident['url'])
                                        <a href="{{ $incident['url'] }}" class="btn btn-sm btn-link">Open report #{{ $incident['id'] }}</a>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($seesTeams)
                {{-- Response teams (FR-48): where they are, and whether they can be sent. --}}
                <section class="panel mt-4" aria-labelledby="map-teams-title" data-live-part="teams">
                    <h2 id="map-teams-title" class="panel-title">
                        {{ auth()->user()->role === \App\Enums\Role::Responder ? 'Your team' : 'Response teams ('.$teams->count().')' }}
                    </h2>

                    @if ($teams->isEmpty())
                        <p class="text-muted mb-0">
                            {{ auth()->user()->role === \App\Enums\Role::Responder ? 'You are not in a team yet.' : 'There are no response teams yet.' }}
                        </p>
                    @else
                        <ul class="list-unstyled mb-0 map-list map-list-scroll" tabindex="0" aria-label="Response teams">
                            @foreach ($teams as $team)
                                <li>
                                    <span class="map-team is-{{ $team['busy'] ? 'busy' : 'available' }} is-key" aria-hidden="true"><i class="bi bi-truck"></i></span>
                                    <div class="map-list-text">
                                        <strong>{{ $team['name'] }}</strong>
                                        <span class="d-block small text-muted">
                                            {{ $team['department'] }}. {{ $team['status_label'] }}.
                                            @if ($team['lat'] === null)
                                                No location saved yet, so it is not on the map.
                                            @elseif ($team['updated'])
                                                Location updated {{ $team['updated'] }}.
                                            @else
                                                At its base.
                                            @endif
                                        </span>
                                        @if ($team['job'])
                                            <span class="d-block small">Working on: {{ $team['job']['type'] }} in {{ $team['job']['place'] }}.</span>
                                        @endif
                                    </div>
                                    @if ($team['lat'] !== null)
                                        <div class="map-list-actions">
                                            <button type="button" class="btn btn-sm btn-outline-dark" data-map-focus="team-{{ $team['id'] }}">
                                                <i class="bi bi-geo-alt" aria-hidden="true"></i> Show on map
                                            </button>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
        </div>

        <div class="col-lg-5">
            {{-- Where to go (FR-47): the closest shelters and hospitals to the person's home. --}}
            <section class="panel mb-4" aria-labelledby="map-places-title" data-live-part="places">
                <h2 id="map-places-title" class="panel-title">Nearest shelters and hospitals</h2>

                @if (! $home)
                    <p class="text-muted mb-0">
                        Add your home location on your <a href="{{ route('profile.edit') }}">profile page</a>
                        to see the ones closest to you. Every shelter and hospital is on the map.
                    </p>
                @elseif ($nearestPlaces->isEmpty())
                    <p class="text-muted mb-0">No shelters or hospitals are listed yet. Call 117 to find the nearest one.</p>
                @else
                    <ul class="list-unstyled mb-0 map-list">
                        @foreach ($nearestPlaces as $place)
                            <li>
                                <span class="map-place is-{{ $place['type'] }} is-key" aria-hidden="true">
                                    <i class="bi {{ $place['type'] === 'shelter' ? 'bi-house-heart-fill' : 'bi-hospital-fill' }}"></i>
                                </span>
                                <div class="map-list-text">
                                    <strong>{{ $place['name'] }}</strong>
                                    <span class="d-block small text-muted">
                                        {{ $place['type_label'] }}, {{ $place['distance_text'] }} from your home
                                    </span>
                                </div>
                                <div class="map-list-actions">
                                    <button type="button" class="btn btn-sm btn-outline-dark" data-map-focus="place-{{ $place['id'] }}">
                                        <i class="bi bi-geo-alt" aria-hidden="true"></i> Show on map
                                    </button>
                                    <a href="{{ $place['directions_url'] }}" class="btn btn-sm btn-link" target="_blank" rel="noopener">Directions</a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- How to leave safely (FR-50). --}}
            <section class="panel" aria-labelledby="map-routes-title" data-live-part="routes">
                <h2 id="map-routes-title" class="panel-title">Evacuation routes ({{ $routes->count() }})</h2>

                @if ($routes->isEmpty())
                    <p class="text-muted mb-0">No evacuation routes are listed yet.</p>
                @else
                    <ul class="list-unstyled mb-0 map-list">
                        @foreach ($routes as $route)
                            <li>
                                <span class="map-route-key @if ($route['in_use']) is-in-use @endif" aria-hidden="true"></span>
                                <div class="map-list-text">
                                    <strong>{{ $route['name'] }}</strong>
                                    @if ($route['in_use'])
                                        <span class="badge route-in-use-badge">In use now</span>
                                    @endif
                                    <span class="d-block small text-muted">{{ $route['district'] }}, {{ $route['length_text'] }} long. {{ $route['description'] }}</span>
                                    @if ($route['in_use'])
                                        <span class="d-block small">
                                            For: {{ collect($route['in_use_for'])->map(fn ($incident) => $incident['type'].' in '.$incident['place'])->join('; ') }}.
                                        </span>
                                    @endif
                                </div>
                                <div class="map-list-actions">
                                    <button type="button" class="btn btn-sm btn-outline-dark" data-map-focus="route-{{ $route['id'] }}">
                                        <i class="bi bi-geo-alt" aria-hidden="true"></i> Show on map
                                    </button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
@endsection
