{{--
| One alert (type "alert", FR-23), one update (type "update", FR-29), one thread message
| (type "message", FR-63), one announcement (type "announcement", FR-61) or one incident shared
| with the person's department (type "shared", FR-64) on the Alerts page.
| $data is the copy saved when it was sent, so it reads the same even if the incident changes later.
--}}
@php
    $unread = $note->read_at === null;
    $icon = match ($note->type) {
        'alert' => 'bi-exclamation-triangle-fill',
        'message' => 'bi-chat-text',
        'announcement' => 'bi-megaphone',
        'shared' => 'bi-share',
        default => 'bi-info-circle',
    };
@endphp

<li @class(['alert-item', 'is-'.$note->type, 'is-unread' => $unread])>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <h2 class="alert-title">
            <i class="bi {{ $icon }}" aria-hidden="true"></i>
            {{ $data['title'] }}
        </h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            @if ($unread) <span class="badge text-bg-dark">New</span> @endif
            @if ($note->type === 'alert')
                @include('partials.severity-badge', ['severity' => \App\Enums\Severity::from($data['severity'])])
            @elseif ($note->type === 'update')
                @include('partials.status-badge', ['status' => \App\Enums\IncidentStatus::from($data['status'])])
            @endif
        </div>
    </div>

    @if ($note->type === 'alert')
        <p class="alert-place">
            {{ $data['place'] }}@if ($data['distance_km'] !== null), {{ \App\Support\Distance::text((float) $data['distance_km']) }} from your home @endif
        </p>
        <p class="mb-2">{{ $data['message'] }}</p>
        <p class="alert-advice"><strong>What to do:</strong> {{ $data['safety_instructions'] }}</p>
    @elseif ($note->type === 'message')
        <p class="alert-place">{{ $data['sender'] }}, {{ $data['sender_work'] }}. {{ $data['place'] }}</p>
        <p class="mb-2">{{ $data['message'] }}</p>
    @elseif ($note->type === 'shared')
        <p class="alert-place">From {{ $data['sender'] }}, {{ $data['sender_work'] }}. {{ $data['place'] }}</p>
        @if ($data['note']) <p class="mb-2">{{ $data['note'] }}</p> @endif
    @elseif ($note->type === 'announcement')
        <p class="alert-place">From {{ $data['sender'] }}, {{ $data['sender_work'] }}, to {{ $data['to'] === 'All departments' ? 'all departments' : $data['to'] }}.</p>
        <p class="mb-2">{{ $data['message'] }}</p>
    @else
        <p class="mb-2">{{ $data['message'] }}</p>
    @endif

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <p class="report-meta">
            {{ $note->created_at->format('j M Y, g:i A') }} ({{ $note->created_at->diffForHumans() }}).
            @if ($note->type === 'alert' && ! empty($data['sms_to'])) A text message was also sent to {{ $data['sms_to'] }}. @endif
            @if ($note->type === 'alert')
                <a href="https://www.google.com/maps?q={{ $data['latitude'] }},{{ $data['longitude'] }}" target="_blank" rel="noopener">Show on map</a>
            @elseif ($note->type === 'message')
                <a href="{{ route('incidents.show', $data['incident_id']) }}#messages">Open the thread</a>
            @elseif ($note->type === 'announcement')
                <a href="{{ route('announcements.show', $data['announcement_id']) }}">Open the announcement</a>
            @elseif ($note->type === 'shared')
                <a href="{{ route('incidents.show', $data['incident_id']) }}">Open the incident</a>
            @elseif (! empty($data['for_reporter']))
                <a href="{{ route('incidents.show', $data['incident_id']) }}">Open report #{{ $data['incident_id'] }}</a>
            @endif
        </p>
        @if ($unread)
            <form method="POST" action="{{ route('alerts.read', $note->id) }}">
                @csrf
                @method('PATCH')
                <button type="submit" class="btn btn-sm btn-outline-dark">Mark as read</button>
            </form>
        @endif
    </div>
</li>
