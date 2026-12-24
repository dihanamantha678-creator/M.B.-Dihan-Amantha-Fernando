@extends('layouts.app')

@section('title', 'Teams')

@section('content')
    @php($availableCount = $teams->filter->isAvailable()->count())

    <header class="mb-4">
        <h1 class="page-title mb-1">Teams</h1>
        <p class="text-muted mb-0">
            @if ($department)
                {{ $department->name }}. A busy team becomes available again when an officer releases it,
                or when its incident is closed.
            @else
                You are not linked to a department yet. Ask an admin to set your department.
            @endif
        </p>
    </header>

    {{--
    | Live (FR-36): resources/js/live.js listens on the department's channel and, when teams
    | are sent, released or moved, fetches this page again and swaps each data-live-part.
    | The location forms are outside those parts, so typing in one is never wiped.
    --}}
    <div @if ($department) data-live-refresh="departments.{{ $department->id }}" data-live-events="teams.changed" @endif>
        <p class="team-summary" data-live-part="summary">
            <strong>{{ $availableCount }} of {{ $teams->count() }}</strong> {{ $teams->count() === 1 ? 'team' : 'teams' }} available.
        </p>

        @if ($teams->isEmpty())
            <section class="panel">
                <p class="text-muted mb-0">Your department has no response teams yet. Ask an administrator to add them.</p>
            </section>
        @endif

        @foreach ($teams as $team)
            @php($bag = $errors->getBag('team'.$team->id))
            <section class="panel team-card mb-3" aria-labelledby="team-{{ $team->id }}-name">
                <div data-live-part="team-{{ $team->id }}">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <h2 id="team-{{ $team->id }}-name" class="panel-title mb-1">{{ $team->name }}</h2>
                        <span class="badge {{ $team->status->badgeClass() }}">{{ $team->status->label() }}</span>
                    </div>

                    @if ($dispatch = $team->currentDispatch)
                        <div class="team-job">
                            <p class="mb-2">
                                At <a href="{{ route('incidents.show', $dispatch->incident) }}" class="report-link">incident #{{ $dispatch->incident_id }}</a>:
                                {{ $dispatch->incident->disasterType->name }} {{ $dispatch->incident->wherePhrase() }}.
                                <span class="text-muted">Sent {{ $dispatch->dispatched_at->diffForHumans() }}.</span>
                            </p>
                            <form method="POST" action="{{ route('dispatches.release', $dispatch) }}"
                                  data-confirm="Release {{ $team->name }} from incident #{{ $dispatch->incident_id }}? Do this when the team has finished there.">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-dark">Release from incident #{{ $dispatch->incident_id }}</button>
                            </form>
                        </div>
                    @endif

                    <dl class="incident-facts mt-3 mb-0">
                        <dt>Location</dt>
                        <dd>
                            @if ($team->hasCoordinates())
                                {{ number_format((float) $team->latitude, 5) }}, {{ number_format((float) $team->longitude, 5) }}
                                <span class="text-muted">
                                    ({{ $team->location_updated_at ? 'updated '.$team->location_updated_at->diffForHumans() : 'base location' }})
                                </span>
                                <a href="https://www.google.com/maps?q={{ $team->latitude }},{{ $team->longitude }}" target="_blank" rel="noopener">Map</a>
                            @else
                                Not known yet
                            @endif
                        </dd>
                        <dt>Responders</dt>
                        <dd>{{ $team->members->isEmpty() ? 'None in this team yet' : $team->members->pluck('name')->join(', ') }}</dd>
                    </dl>
                </div>

                {{-- FR-37. Opened by itself after a mistake, so the error is in view. --}}
                <details class="team-location-form" @if ($bag->any()) open @endif>
                    <summary>Update location</summary>
                    <form method="POST" action="{{ route('teams.location.update', $team) }}" class="mt-2">
                        @csrf
                        @method('PATCH')
                        <div class="row g-2">
                            <div class="col-sm-6">
                                <label for="lat-{{ $team->id }}" class="form-label small">Latitude</label>
                                <input type="text" inputmode="decimal" name="latitude" id="lat-{{ $team->id }}"
                                       value="{{ $bag->any() ? old('latitude') : $team->latitude }}"
                                       @class(['form-control', 'is-invalid' => $bag->has('latitude')])>
                                @if ($bag->has('latitude')) <div class="invalid-feedback">{{ $bag->first('latitude') }}</div> @endif
                            </div>
                            <div class="col-sm-6">
                                <label for="lng-{{ $team->id }}" class="form-label small">Longitude</label>
                                <input type="text" inputmode="decimal" name="longitude" id="lng-{{ $team->id }}"
                                       value="{{ $bag->any() ? old('longitude') : $team->longitude }}"
                                       @class(['form-control', 'is-invalid' => $bag->has('longitude')])>
                                @if ($bag->has('longitude')) <div class="invalid-feedback">{{ $bag->first('longitude') }}</div> @endif
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <button type="submit" class="btn btn-sm btn-dark">Save location</button>
                            <button type="button" class="btn btn-sm btn-outline-dark" data-gps-fill data-rough-after="100000"
                                    data-blocked-message="Location was blocked. Type the numbers instead.">
                                <i class="bi bi-crosshair" aria-hidden="true"></i> Use this device's location
                            </button>
                        </div>
                        <p class="form-text mb-0" data-gps-status role="status"></p>
                    </form>
                </details>
            </section>
        @endforeach
    </div>
@endsection
