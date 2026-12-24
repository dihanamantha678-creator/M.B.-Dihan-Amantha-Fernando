{{-- One report in a list (dashboard, My reports). Use: @include('partials.report-item', ['incident' => $incident]) --}}
<li @class(['report', 'is-finished' => ! $incident->status->isActive()])>
    <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
            <a href="{{ route('incidents.show', $incident) }}" class="report-link">{{ $incident->disasterType->name }}</a>
            <span class="text-muted">{{ $incident->wherePhrase() }}</span>
        </div>
        @include('partials.severity-badge', ['severity' => $incident->severity])
    </div>
    @include('partials.stage-track', ['incident' => $incident, 'withSentTime' => true])
</li>
