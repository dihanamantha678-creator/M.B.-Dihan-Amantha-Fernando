@extends('layouts.app')

@section('title', $incident->disasterType->name.' report')

@section('content')
    @php
        $viewer = auth()->user();
        $isReporter = $incident->reporter()->is($viewer);
    @endphp

    {{-- IncidentController::placeFor() decides where "back" goes for this viewer. --}}
    <a href="{{ $back['url'] }}" class="back-link">
        <i class="bi bi-arrow-left" aria-hidden="true"></i> {{ $back['label'] }}
    </a>
    <h1 class="page-title mt-2 mb-1">{{ $incident->disasterType->name }} {{ $incident->wherePhrase() }}</h1>
    <p class="text-muted mb-4">Report #{{ $incident->id }}, sent {{ $incident->created_at->format('j M Y, g:i A') }}</p>

    {{--
    | Live updates (FR-44): resources/js/live.js listens on this report's private channel.
    | When it hears "status.changed", it fetches data-live-url and replaces each data-live-part.
    --}}
    {{-- Filled by resources/js/live.js when the stage changes. role="status": screen readers read it out. --}}
    <div data-live-message role="status" aria-live="polite"></div>

    <div class="row g-4" data-live-incident="{{ $incident->id }}" data-live-url="{{ route('incidents.live', $incident) }}">
        <div class="col-lg-8">
            <section class="panel mb-4" aria-labelledby="progress-title" data-live-part="progress">
                @include('incidents.partials.progress')
            </section>

            {{-- Teams sent (FR-35). Always on the page, so live updates have a place to show teams arriving. --}}
            <section class="panel mb-4" aria-labelledby="teams-title" data-live-part="teams">
                @include('incidents.partials.teams')
            </section>

            {{-- The message thread (FR-60): only for the people working on the incident, never the civilian who reported it. --}}
            @can('readThread', $incident)
                <section class="panel mb-4" id="messages" aria-labelledby="messages-title" data-live-part="messages">
                    @include('incidents.partials.messages')
                </section>
            @elseif (auth()->user()->isOfficer())
                <section class="panel mb-4" aria-labelledby="messages-title">
                    <h2 id="messages-title" class="panel-title">Messages</h2>
                    <p class="text-secondary mb-0">Only the departments this incident was sent to, the teams sent to it, government officers and admins can read its messages.</p>
                </section>
            @endcan

            <section class="panel" aria-labelledby="details-title">
                <h2 id="details-title" class="panel-title">What was reported</h2>
                <dl class="incident-facts">
                    <dt>Type</dt>
                    <dd>{{ $incident->disasterType->name }}</dd>
                    <dt>Severity</dt>
                    <dd>@include('partials.severity-badge', ['severity' => $incident->severity])</dd>
                    <dt>Reported by</dt>
                    <dd>
                        @if ($isReporter)
                            You
                        @else
                            {{ $incident->reporter->name }}
                            @if ($incident->reporter->phone)
                                (<a href="tel:{{ $incident->reporter->phone }}">{{ $incident->reporter->phone }}</a>)
                            @endif
                        @endif
                    </dd>
                    @if ($incident->duplicate_of_id && $viewer->isOfficer())
                        <dt>Same as</dt>
                        <dd><a href="{{ route('incidents.show', $incident->duplicate_of_id) }}">Report #{{ $incident->duplicate_of_id }}</a></dd>
                    @endif
                    @if ($incident->verified_at)
                        <dt>Verified</dt>
                        <dd>
                            {{ $incident->verified_at->format('j M Y, g:i A') }}
                            @if ($viewer->isOfficer() && $incident->verifier) by {{ $incident->verifier->name }} @endif
                        </dd>
                    @endif
                </dl>
                <p class="incident-description">{{ $incident->description }}</p>
            </section>

            {{-- Evidence (FR-14). Each file comes through IncidentMediaController, which checks who is asking (NFR-07). --}}
            <section class="panel mt-4" aria-labelledby="evidence-title">
                <h2 id="evidence-title" class="panel-title">Photos and videos</h2>
                @if ($incident->media->isEmpty())
                    <p class="text-muted mb-0">No photos or videos were attached.</p>
                @else
                    <ul class="evidence-grid">
                        @foreach ($incident->media as $item)
                            @php($url = route('incidents.media.show', [$incident, $item]))
                            <li>
                                @if ($item->file_type === \App\Enums\MediaType::Video)
                                    <video controls preload="metadata" src="{{ $url }}"></video>
                                @else
                                    <a href="{{ $url }}" target="_blank" rel="noopener">
                                        <img src="{{ $url }}" alt="Photo {{ $loop->iteration }} sent with this report" loading="lazy">
                                    </a>
                                @endif
                                <span class="evidence-meta">{{ $item->original_name }}, {{ $item->sizeText() }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div class="col-lg-4">
            {{-- Verify or reject (FR-17, FR-19). IncidentPolicy::review(): government officers, while still Reported. --}}
            @can('review', $incident)
                <section class="panel decision-panel mb-4" aria-labelledby="decision-title" data-decision-panel>
                    <h2 id="decision-title" class="panel-title">Your decision</h2>
                    <p class="small">
                        Check the description, location and evidence first. Verifying makes this an active incident
                        that departments work on.
                    </p>

                    <form method="POST" action="{{ route('incidents.verify', $incident) }}"
                          data-confirm="Verify report #{{ $incident->id }}? It becomes an active incident.">
                        @csrf
                        <label for="note" class="form-label">Note (optional)</label>
                        <textarea id="note" name="note" rows="2" maxlength="500" class="form-control mb-2"
                                  placeholder="For example: confirmed by phone with the reporter">{{ old('note') }}</textarea>
                        <button type="submit" class="btn btn-dark w-100">
                            <i class="bi bi-check2-circle" aria-hidden="true"></i> Verify report
                        </button>
                    </form>

                    <hr>

                    <form method="POST" action="{{ route('incidents.reject', $incident) }}"
                          data-confirm="Reject report #{{ $incident->id }}? The reporter will see your reason.">
                        @csrf
                        @if ($duplicates->isNotEmpty())
                            <fieldset class="mb-3">
                                <legend class="form-label fs-6">Is this the same incident as one of these?</legend>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="duplicate_of_id" id="duplicate-none" value=""
                                           @checked(! old('duplicate_of_id'))>
                                    <label class="form-check-label" for="duplicate-none">No, it is a different incident</label>
                                </div>
                                @foreach ($duplicates as $match)
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="duplicate_of_id" id="duplicate-{{ $match->id }}"
                                               value="{{ $match->id }}" @checked((int) old('duplicate_of_id') === $match->id)>
                                        <label class="form-check-label" for="duplicate-{{ $match->id }}">
                                            <a href="{{ route('incidents.show', $match) }}" target="_blank" rel="noopener">#{{ $match->id }}</a>
                                            {{ $match->disasterType->name }} {{ $match->wherePhrase() }},
                                            {{ \App\Support\Distance::text($match->distance_km) }} away, {{ $match->status->label() }}
                                        </label>
                                    </div>
                                @endforeach
                                @error('duplicate_of_id') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </fieldset>
                        @endif

                        <label for="reason" class="form-label">Reason for rejecting</label>
                        <textarea id="reason" name="reason" rows="2" maxlength="500" aria-describedby="reason-help"
                                  class="form-control @error('reason') is-invalid @enderror">{{ old('reason') }}</textarea>
                        <div id="reason-help" class="form-text mb-2">
                            The reporter sees this.{{ $duplicates->isNotEmpty() ? ' Not needed when you choose a matching incident above.' : '' }}
                        </div>
                        @error('reason') <div class="invalid-feedback d-block mb-2">{{ $message }}</div> @enderror
                        <button type="submit" class="btn btn-outline-danger w-100">
                            <i class="bi bi-x-circle" aria-hidden="true"></i> Reject report
                        </button>
                    </form>
                </section>
            @endcan

            {{--
            | Send teams (FR-35) and update the stage (FR-42). The policies decide who sees them.
            | Both are live parts: when the stage changes or teams are sent, live.js swaps them for
            | fresh copies (keeping what the officer ticked or typed), so their choices stay current.
            --}}
            <div data-live-part="send">
                @can('sendTeams', $incident)
                    @include('incidents.partials.send-teams')
                @endcan
            </div>
            <div data-live-part="stage">
                @can('updateStage', $incident)
                    @include('incidents.partials.stage')
                @endcan
            </div>
            {{-- Share with another department (FR-64). Live too: another officer may share it first. --}}
            <div data-live-part="share">
                @can('share', $incident)
                    @include('incidents.partials.share')
                @endcan
            </div>

            <section class="panel mb-4" aria-labelledby="location-title">
                <h2 id="location-title" class="panel-title">Location</h2>
                <dl class="incident-facts">
                    <dt>District</dt>
                    <dd>{{ $incident->district }}</dd>
                    @if ($incident->location_note)
                        <dt>Place</dt>
                        <dd>{{ $incident->location_note }}</dd>
                    @endif
                    <dt>Position</dt>
                    <dd>{{ number_format((float) $incident->latitude, 5) }}, {{ number_format((float) $incident->longitude, 5) }}</dd>
                    @if ($incident->location_source)
                        <dt>Source</dt>
                        <dd>
                            {{ $incident->location_source->label() }}@if ($incident->locationAccuracyText()), accurate to about {{ $incident->locationAccuracyText() }}@endif
                        </dd>
                    @endif
                </dl>
                @if ($incident->hasRoughLocation())
                    <p class="location-warning">
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        This pin is only rough. Use the place description to find the exact spot.
                    </p>
                @endif
                <a href="https://www.google.com/maps?q={{ $incident->latitude }},{{ $incident->longitude }}" target="_blank" rel="noopener">
                    Open in Google Maps
                </a>

                {{-- The way out for the people who were alerted (FR-50). --}}
                @if ($nearestRoute)
                    <p class="incident-route">
                        <i class="bi bi-signpost-split" aria-hidden="true"></i>
                        <span>
                            Nearest evacuation route: <strong>{{ $nearestRoute['route']->name }}</strong>,
                            {{ \App\Support\Distance::text($nearestRoute['km']) }} away.
                            @if ($nearestRoute['route']->destination)
                                It ends at {{ $nearestRoute['route']->destination->name }}.
                            @endif
                            <a href="{{ route('map.index', ['focus' => 'route-'.$nearestRoute['route']->id]) }}">Show it on the map</a>
                        </span>
                    </p>
                @endif
            </section>

            {{-- The full history (FR-43), updated live (FR-44). --}}
            <section class="panel" aria-labelledby="history-title">
                <h2 id="history-title" class="panel-title">History</h2>
                <div data-live-part="history">
                    @include('incidents.partials.history')
                </div>
            </section>
        </div>
    </div>
@endsection
