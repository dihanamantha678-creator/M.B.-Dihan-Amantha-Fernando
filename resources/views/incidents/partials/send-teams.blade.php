{{--
| "Send a team" (FR-35, FR-36). Only shown when IncidentPolicy::sendTeams() allows it:
| a department officer, on an incident routed to their department, verified and not closed.
| Busy teams are listed but can't be ticked. The server checks again when the form is sent.
--}}
@php($availableCount = $teamsToSend->filter->isAvailable()->count())

<section class="panel decision-panel mb-4" aria-labelledby="send-title">
    <h2 id="send-title" class="panel-title">Send a team</h2>

    @if ($teamsToSend->isEmpty())
        <p class="mb-0">Your department has no response teams yet. Ask an administrator to add them.</p>
    @else
        @php($error = $errors->first('teams') ?: $errors->first('teams.*'))
        @if ($error)
            <div class="alert alert-danger py-2 small" role="alert">{{ $error }}</div>
        @endif

        <form method="POST" action="{{ route('incidents.dispatches.store', $incident) }}">
            @csrf
            <fieldset>
                <legend class="form-text mt-0 mb-2">Your department's teams, nearest first. Tick one or more.</legend>
                @foreach ($teamsToSend as $team)
                    <div class="form-check team-option">
                        <input class="form-check-input" type="checkbox" name="teams[]" value="{{ $team->id }}" id="team-{{ $team->id }}"
                               @disabled(! $team->isAvailable())
                               aria-describedby="team-{{ $team->id }}-note">
                        <label class="form-check-label" for="team-{{ $team->id }}">{{ $team->name }}</label>
                        <span class="team-option-note" id="team-{{ $team->id }}-note">
                            @if (! $team->isAvailable())
                                Busy{{ $team->currentDispatch ? ' at incident #'.$team->currentDispatch->incident_id : '' }}
                            @elseif ($team->distance_km !== null)
                                {{-- Not "away@if": Blade ignores a directive straight after a letter (as in an email address). --}}
                                {{ \App\Support\Distance::text((float) $team->distance_km) }} away{{ $team->location_updated_at ? ', location from '.$team->location_updated_at->diffForHumans() : '' }}
                            @else
                                Location not known
                            @endif
                        </span>
                    </div>
                @endforeach
            </fieldset>

            @if ($availableCount === 0)
                <p class="small mt-2 mb-0">
                    All your teams are busy. Release a team on the <a href="{{ route('department.teams.index') }}">Teams page</a> when it finishes.
                </p>
            @else
                <button type="submit" class="btn btn-dark w-100 mt-3">
                    <i class="bi bi-truck" aria-hidden="true"></i> Send selected teams
                </button>
            @endif
        </form>
    @endif
</section>
