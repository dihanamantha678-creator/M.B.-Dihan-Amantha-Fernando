@extends('layouts.app')

@section('title', 'Incidents for my department')

@section('content')
    @php($tabs = ['waiting' => 'Needs a team', 'responding' => 'Responding', 'closed' => 'Closed'])

    <header class="mb-3">
        <h1 class="page-title mb-1">Incidents</h1>
        <p class="text-muted mb-0">
            @if ($department)
                Sent to {{ $department->name }}. Most serious first, then the longest waiting.
            @else
                You are not linked to a department yet. Ask an admin to set your department.
            @endif
        </p>
    </header>

    <nav class="mb-3" aria-label="Incident groups">
        <ul class="nav nav-underline">
            @foreach ($tabs as $key => $label)
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => $show === $key]) @if ($show === $key) aria-current="page" @endif
                       href="{{ route('department.incidents.index', ['show' => $key]) }}">
                        {{ $label }} <span class="text-muted">({{ $counts[$key] }})</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    {{-- Live (FR-34): resources/js/live.js shows the banner and marks incidents whose stage changes. --}}
    <section class="panel" aria-label="{{ $tabs[$show] }}" @if ($department) data-live-department-list="{{ $department->id }}" @endif>
        <div class="queue-new-reports" data-new-incidents hidden>
            <i class="bi bi-bell" aria-hidden="true"></i>
            <span data-new-incidents-text role="status"></span>
            <a href="{{ route('department.incidents.index') }}">Show them</a>
        </div>

        @if ($incidents->isEmpty())
            <p class="text-muted mb-0">
                {{ match ($show) {
                    'waiting' => 'No incidents are waiting for a team. Verified incidents for your department appear here.',
                    'responding' => 'No incidents are being responded to right now.',
                    default => 'No closed incidents yet.',
                } }}
            </p>
        @else
            <ul class="list-unstyled mb-0">
                @foreach ($incidents as $incident)
                    @php($others = $incident->departments->where('id', '!=', $department->id)->sortBy('name')->pluck('name'))
                    @php($sharedWithUs = $incident->shares->firstWhere('department_id', $department->id))
                    <li class="queue-item" data-incident-item="{{ $incident->id }}">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <a href="{{ route('incidents.show', $incident) }}" class="report-link">{{ $incident->disasterType->name }}</a>
                                <span class="text-muted">{{ $incident->wherePhrase() }}</span>
                            </div>
                            @include('partials.severity-badge', ['severity' => $incident->severity])
                        </div>
                        <p class="queue-description">{{ Str::limit($incident->description, 160) }}</p>
                        {{-- Shared with this department by another officer (FR-64): who asked, and why. --}}
                        @if ($sharedWithUs)
                            <p class="share-line mb-1">
                                <i class="bi bi-share" aria-hidden="true"></i>
                                Shared with your department{{ $sharedWithUs->sharer ? ' by '.$sharedWithUs->sharer->name.', '.$sharedWithUs->sharer->workLabel() : '' }},
                                {{ $sharedWithUs->created_at->diffForHumans() }}.
                                @if ($sharedWithUs->note) <span class="share-note">“{{ $sharedWithUs->note }}”</span> @endif
                            </p>
                        @endif
                        <p class="report-meta">
                            {{ $incident->status->label() }}.
                            @if ($incident->verified_at) Verified {{ $incident->verified_at->diffForHumans() }}. @endif
                            @if ($others->isNotEmpty()) Also sent to {{ $others->join(', ', ' and ') }}. @endif
                            @if ($incident->hasRoughLocation())
                                <span class="text-warning-emphasis">Rough location.</span>
                            @endif
                        </p>
                        <a href="{{ route('incidents.show', $incident) }}" class="btn btn-sm btn-dark mt-2" data-incident-action>Open incident #{{ $incident->id }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <div class="mt-3">{{ $incidents->links() }}</div>
@endsection
