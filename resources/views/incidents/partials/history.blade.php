{{--
| Every stage change, oldest first (FR-43).
| Used by the report page and sent again by IncidentController::live() when the stage changes (FR-44).
| Officers' names are shown to officers only (NFR-07).
--}}
<ol class="history-list">
    @foreach ($incident->statusUpdates as $update)
        <li>
            <div class="fw-semibold">{{ $update->to_status->label() }}</div>
            <div class="history-meta">
                {{ $update->created_at->format('j M Y, g:i A') }}
                @if (auth()->user()->isOfficer() && $update->updater) by {{ $update->updater->name }} @endif
            </div>
            @if ($update->note)
                <div class="small">{{ $update->note }}</div>
            @endif
        </li>
    @endforeach
</ol>
