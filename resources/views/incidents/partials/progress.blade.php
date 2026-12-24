{{--
| The report's progress: badge, stage bar and a note while it waits.
| Used by the report page and sent again by IncidentController::live() when the stage changes (FR-44).
--}}
<div class="d-flex justify-content-between align-items-center gap-2 mb-2">
    <h2 id="progress-title" class="panel-title mb-0">Progress</h2>
    @include('partials.status-badge', ['status' => $incident->status])
</div>
@include('partials.stage-track', ['incident' => $incident])
@php
    // Routed by the rules (FR-31), then shared by an officer (FR-64). Shared ones get their own line.
    $sharedIds = $incident->shares->pluck('department_id');
    $routed = $incident->departments->whereNotIn('id', $sharedIds)->sortBy('name')->pluck('name');
    $viewer = auth()->user();
@endphp
@if ($routed->isNotEmpty())
    {{-- Where the incident was routed. Everyone who can open the report may see this. --}}
    <p class="small mt-2 mb-0">Sent to {{ $routed->join(', ', ' and ') }}.</p>
@endif
@foreach ($incident->shares as $share)
    {{-- Who shared it is for staff. The note is internal, like the thread: never for the reporter. --}}
    <p class="small mt-1 mb-0 share-line">
        <i class="bi bi-share" aria-hidden="true"></i>
        Shared with {{ $share->department->name }}@if ($viewer->isOfficer() && $share->sharer) by {{ $share->sharer->name }}, {{ $share->sharer->workLabel() }}@endif,
        {{ $share->created_at->format('j M, g:i A') }}.
        @if ($share->note && $viewer->can('readThread', $incident))
            <span class="share-note">“{{ $share->note }}”</span>
        @endif
    </p>
@endforeach
@if ($incident->status === \App\Enums\IncidentStatus::Reported)
    <p class="small mt-2 mb-0">A government officer will check this report. Alerts go out only after it is verified.</p>
@endif
