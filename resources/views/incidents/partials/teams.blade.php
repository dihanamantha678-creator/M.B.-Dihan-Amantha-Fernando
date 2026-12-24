{{--
| The teams sent to this incident (FR-35, FR-36). Shown to everyone who can open the page,
| and refreshed live by resources/js/live.js through IncidentController::live().
--}}
@php
    [$working, $finished] = $incident->dispatches->sortBy('dispatched_at')->partition(fn ($dispatch) => $dispatch->isOngoing());
    $isOfficer = auth()->user()->isOfficer();
@endphp

<h2 id="teams-title" class="panel-title">Response teams</h2>

@if ($incident->dispatches->isEmpty())
    <p class="text-muted mb-0">
        {{ match (true) {
            $incident->status->acceptsTeams() => 'No teams have been sent yet.',
            $incident->status === \App\Enums\IncidentStatus::Reported => 'Teams are sent once an officer has verified the report.',
            default => 'No teams were sent.',
        } }}
    </p>
@else
    <ul class="team-list">
        @foreach ($working->concat($finished) as $dispatch)
            <li @class(['team-row', 'is-finished' => ! $dispatch->isOngoing()])>
                <div>
                    <span class="team-name">{{ $dispatch->responseTeam->name }}</span>
                    <span class="text-muted">{{ $dispatch->responseTeam->department->name }}</span>
                    <p class="report-meta">
                        Sent {{ $dispatch->dispatched_at->format('j M, g:i A') }}@if ($isOfficer && $dispatch->dispatcher) by {{ $dispatch->dispatcher->name }}@endif.
                        @if ($dispatch->isOngoing())
                            Working here now.
                        @else
                            Finished {{ $dispatch->completed_at->format('j M, g:i A') }}.
                        @endif
                    </p>
                </div>
                @if ($dispatch->isOngoing())
                    @can('release', $dispatch)
                        <form method="POST" action="{{ route('dispatches.release', $dispatch) }}"
                              data-confirm="Release {{ $dispatch->responseTeam->name }} from incident #{{ $incident->id }}? Do this when the team has finished here.">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-dark">Release</button>
                        </form>
                    @endcan
                @endif
            </li>
        @endforeach
    </ul>
@endif
