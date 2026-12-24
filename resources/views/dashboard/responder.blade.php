@extends('layouts.app')

@section('title', 'Responder dashboard')

@section('content')
    @if (! $team)
        <x-hero :title="App\Support\Greeting::text().', '.auth()->user()->name" lead="Emergency responder: not in a team yet." />
        <div class="alert alert-warning">Ask an administrator to add you to a response team.</div>
        @include('dashboard.partials.announcements')
    @else
        {{--
        | Live (FR-38): resources/js/live.js listens on the team's channel and on each incident
        | the team is at, and on the responder's own channel for new announcements. When something
        | changes it fetches this page again and swaps each data-live-part, so a new job appears
        | without a reload.
        --}}
        <div data-live-refresh="teams.{{ $team->id }} {{ $ongoing->map(fn ($dispatch) => 'incidents.'.$dispatch->incident_id)->join(' ') }} App.Models.User.{{ auth()->id() }}"
             data-live-events="teams.changed status.changed notification">
        <div data-live-part="hero">
            @php($job = $ongoing->first()?->incident)
            <x-hero :title="App\Support\Greeting::text().', '.auth()->user()->name"
                    :lead="'Emergency responder: '.$team->name.', '.$team->department->name.'. '.($job
                        ? 'Your team is sent to '.$ongoing->count().' '.Str::plural('incident', $ongoing->count()).'.'
                        : 'No jobs right now.')">
                @if ($job)
                    <a href="{{ route('incidents.show', $job) }}" class="btn btn-accent">
                        <i class="bi bi-arrow-right-circle" aria-hidden="true"></i> Open the newest job
                    </a>
                @endif
                <x-slot:aside>
                    <div @class(['hero-status', 'is-busy' => ! $team->isAvailable()])>
                        <span class="hero-status-label">Team status</span>
                        <span class="hero-status-value">
                            <i class="bi {{ $team->isAvailable() ? 'bi-check-circle' : 'bi-truck' }}" aria-hidden="true"></i>
                            {{ $team->status->label() }}
                        </span>
                    </div>
                </x-slot:aside>
            </x-hero>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <section class="panel" aria-labelledby="jobs-title" data-live-part="jobs">
                    <h2 id="jobs-title" class="panel-title">
                        Where your team is sent
                        @if ($ongoing->isNotEmpty()) <span class="text-muted fw-normal">({{ $ongoing->count() }})</span> @endif
                    </h2>

                    @forelse ($ongoing as $dispatch)
                        @php($incident = $dispatch->incident)
                        <article class="job" aria-labelledby="job-{{ $incident->id }}">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <h3 id="job-{{ $incident->id }}" class="job-title">
                                    {{ $incident->disasterType->name }} <span class="text-muted fw-normal">{{ $incident->wherePhrase() }}</span>
                                </h3>
                                @include('partials.severity-badge', ['severity' => $incident->severity])
                            </div>
                            <p class="queue-description">{{ Str::limit($incident->description, 220) }}</p>
                            <p class="report-meta">
                                @include('partials.status-badge', ['status' => $incident->status])
                                Sent {{ $dispatch->dispatched_at->diffForHumans() }}@if ($dispatch->dispatcher) by {{ $dispatch->dispatcher->name }}@endif.
                                @if ($incident->hasRoughLocation())
                                    <span class="text-warning-emphasis">Rough location: use the place description.</span>
                                @endif
                            </p>
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <a href="{{ route('incidents.show', $incident) }}" class="btn btn-sm btn-dark">Open incident #{{ $incident->id }}</a>
                                {{-- Starts from the team's last saved location, so Google Maps doesn't have to guess (App\Support\Directions). --}}
                                <a href="{{ \App\Support\Directions::url(
                                        (float) $incident->latitude, (float) $incident->longitude,
                                        $team?->latitude !== null ? (float) $team->latitude : null,
                                        $team?->longitude !== null ? (float) $team->longitude : null,
                                        'driving') }}"
                                   class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener">
                                    <i class="bi bi-sign-turn-right" aria-hidden="true"></i> Directions
                                </a>
                            </div>
                        </article>
                    @empty
                        <p class="text-muted mb-0">No jobs right now. When an officer sends your team, the job appears here straight away.</p>
                    @endforelse
                </section>

                <section class="panel mt-4" aria-labelledby="earlier-title" data-live-part="earlier">
                    <h2 id="earlier-title" class="panel-title">Earlier jobs</h2>
                    @forelse ($earlier as $dispatch)
                        <p class="report-meta @if (! $loop->last) mb-2 @endif">
                            <a href="{{ route('incidents.show', $dispatch->incident) }}">#{{ $dispatch->incident_id }} {{ $dispatch->incident->disasterType->name }}</a>
                            {{ $dispatch->incident->wherePhrase() }}, finished {{ $dispatch->completed_at->diffForHumans() }}.
                        </p>
                    @empty
                        <p class="text-muted small mb-0">None yet.</p>
                    @endforelse
                </section>
            </div>

            <div class="col-lg-4">
                <section class="panel mb-4" aria-labelledby="team-title" data-live-part="team">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <h2 id="team-title" class="panel-title">{{ $team->name }}</h2>
                        <span class="badge {{ $team->status->badgeClass() }}">{{ $team->status->label() }}</span>
                    </div>
                    <p class="small mb-0">
                        {{ $team->isAvailable() ? 'Ready to be sent.' : 'Busy until an officer releases the team.' }}
                        Team: {{ $team->members->pluck('name')->join(', ') }}.
                    </p>
                    <ul class="member-list" aria-hidden="true">
                        @foreach ($team->members as $member)
                            <li class="member">
                                <span class="member-avatar">{{ App\Support\Initials::of($member->name) }}</span>
                                <span class="member-name">{{ $member->name }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>

                @include('dashboard.partials.announcements')

                {{-- FR-37: a responder saves where the team is, so officers can send the nearest team. --}}
                <section class="panel" aria-labelledby="location-title">
                    <h2 id="location-title" class="panel-title">Team location</h2>
                    <p class="small">
                        @if ($team->location_updated_at)
                            Last saved {{ $team->location_updated_at->diffForHumans() }}.
                        @else
                            Officers see the team's base location until someone saves a new one.
                        @endif
                    </p>
                    @php($bag = $errors->getBag('team'.$team->id))
                    <form method="POST" action="{{ route('teams.location.update', $team) }}">
                        @csrf
                        @method('PATCH')
                        <button type="button" class="btn btn-outline-dark w-100" data-gps-fill data-rough-after="100000"
                                data-blocked-message="Location was blocked. Allow location for this site, or type the numbers.">
                            <i class="bi bi-crosshair" aria-hidden="true"></i> Use my current location
                        </button>
                        <p class="form-text" data-gps-status role="status"></p>
                        <div class="row g-2">
                            <div class="col-6">
                                <label for="latitude" class="form-label small">Latitude</label>
                                <input type="text" inputmode="decimal" name="latitude" id="latitude"
                                       value="{{ $bag->any() ? old('latitude') : $team->latitude }}"
                                       @class(['form-control', 'is-invalid' => $bag->has('latitude')])>
                            </div>
                            <div class="col-6">
                                <label for="longitude" class="form-label small">Longitude</label>
                                <input type="text" inputmode="decimal" name="longitude" id="longitude"
                                       value="{{ $bag->any() ? old('longitude') : $team->longitude }}"
                                       @class(['form-control', 'is-invalid' => $bag->has('longitude')])>
                            </div>
                        </div>
                        @if ($bag->any()) <div class="text-danger small mt-1">{{ $bag->first() }}</div> @endif
                        <button type="submit" class="btn btn-dark w-100 mt-2">Save team location</button>
                    </form>
                </section>

            </div>
        </div>
        </div>
    @endif
@endsection
