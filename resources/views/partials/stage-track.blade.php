{{--
| The six-stage progress bar for one incident, with its words.
| Use: @include('partials.stage-track', ['incident' => $incident, 'withSentTime' => true])
--}}
@php
    $step = $incident->status->step();
    $stageCount = count(\App\Enums\IncidentStatus::track());
@endphp

@if ($step)
    {{-- One segment per stage, filled up to the current one. --}}
    <div class="report-track" role="img" aria-label="Stage {{ $step }} of {{ $stageCount }}: {{ $incident->status->label() }}">
        @for ($i = 1; $i <= $stageCount; $i++)
            <span @class(['is-done' => $i <= $step])></span>
        @endfor
    </div>
    <p class="report-meta">
        Stage {{ $step }} of {{ $stageCount }}: {{ $incident->status->label() }}.
        @if ($withSentTime ?? false) Sent {{ $incident->created_at->diffForHumans() }}. @endif
    </p>
@else
    <p class="report-meta report-rejected">
        Not accepted{{ $incident->rejection_reason ? ': '.$incident->rejection_reason : '' }}.
        @if ($withSentTime ?? false) Sent {{ $incident->created_at->diffForHumans() }}. @endif
    </p>
@endif
