{{--
| "Update the stage" (FR-42). IncidentPolicy::updateStage() decides who sees it.
| The choices are the stages allowed next (FR-41). The hidden "from" field is the stage this
| page shows: if another officer moves the incident first, the server notices and changes nothing.
--}}
@php
    $choices = $incident->status->officerChoices();
    $neverHadTeam = $incident->dispatches->isEmpty();
    $closedChoice = \App\Enums\IncidentStatus::Closed;
@endphp

<section class="panel decision-panel mb-4" aria-labelledby="stage-title">
    <h2 id="stage-title" class="panel-title">Update the stage</h2>
    <p class="small">
        Now: <strong>{{ $incident->status->label() }}</strong>.
        @if ($incident->status === \App\Enums\IncidentStatus::UnderInvestigation)
            Sending a team moves it to Emergency Response Dispatched.
        @endif
        Stages can't be moved back.
    </p>

    <form method="POST" action="{{ route('incidents.stage.update', $incident) }}"
          data-confirm="Change the stage of incident #{{ $incident->id }}? Stages can't be moved back.">
        @csrf
        @method('PATCH')
        <input type="hidden" name="from" value="{{ $incident->status->value }}">

        <fieldset class="mb-3">
            <legend class="form-label fs-6 mb-1">Next stage</legend>
            @foreach ($choices as $choice)
                <div class="form-check stage-option">
                    <input class="form-check-input" type="radio" name="status" id="stage-{{ $choice->value }}" value="{{ $choice->value }}"
                           @checked(old('status') === $choice->value || count($choices) === 1)
                           aria-describedby="stage-{{ $choice->value }}-note">
                    <label class="form-check-label" for="stage-{{ $choice->value }}">{{ $choice->label() }}</label>
                    <span class="team-option-note" id="stage-{{ $choice->value }}-note">
                        {{ $choice === $closedChoice && $neverHadTeam ? 'Resolved without sending a team, for example a false alarm.' : $choice->meaning() }}
                    </span>
                </div>
            @endforeach
            @error('status') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </fieldset>

        <label for="stage-note" class="form-label">
            Note {{ $neverHadTeam && in_array($closedChoice, $choices, true) ? '(needed when closing)' : '(optional)' }}
        </label>
        <textarea id="stage-note" name="note" rows="2" maxlength="500" aria-describedby="stage-note-help"
                  class="form-control @error('note') is-invalid @enderror">{{ old('note') }}</textarea>
        <div id="stage-note-help" class="form-text mb-2">Shown in the history, where the reporter sees it too.</div>
        @error('note') <div class="invalid-feedback d-block mb-2">{{ $message }}</div> @enderror

        <button type="submit" class="btn btn-dark w-100">Update stage</button>
    </form>
</section>
