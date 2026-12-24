@extends('layouts.app')

@section('title', 'Verification queue')

@section('content')
    <header class="mb-4">
        <h1 class="page-title mb-1">Verification queue</h1>
        <p class="text-muted mb-0">
            {{ $waitingTotal }} {{ Str::plural('report', $waitingTotal) }} waiting. Most serious first, then the longest waiting.
        </p>
    </header>

    {{-- Filters use GET, so the filtered list has its own address and survives a page refresh. --}}
    <form method="GET" action="{{ route('verification.index') }}" class="queue-filters mb-3" aria-label="Filter the queue">
        <div>
            <label for="district" class="form-label small mb-1">District</label>
            <select id="district" name="district" class="form-select">
                <option value="">All districts</option>
                @foreach ($districts as $district)
                    <option value="{{ $district }}" @selected(($filters['district'] ?? null) === $district)>{{ $district }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="type" class="form-label small mb-1">Disaster type</label>
            <select id="type" name="type" class="form-select">
                <option value="">All types</option>
                @foreach ($disasterTypes as $type)
                    <option value="{{ $type->id }}" @selected((int) ($filters['type'] ?? 0) === $type->id)>{{ $type->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="queue-filter-actions">
            <button type="submit" class="btn btn-outline-dark">Filter</button>
            @if ($filters)
                <a href="{{ route('verification.index') }}" class="btn btn-link">Clear</a>
            @endif
        </div>
    </form>

    {{-- Live (Part 5): resources/js/live.js shows the banner and marks reports other officers decide. --}}
    <section class="panel" aria-label="Reports waiting for verification" data-live-queue>
        <div class="queue-new-reports" data-new-reports hidden>
            <i class="bi bi-bell" aria-hidden="true"></i>
            <span data-new-reports-text role="status"></span>
            <a href="{{ request()->fullUrl() }}">Show them</a>
        </div>

        @if ($reports->isEmpty())
            <p class="text-muted mb-0">
                {{ $filters ? 'No waiting reports match these filters.' : 'Nothing is waiting. New reports from civilians appear here.' }}
            </p>
        @else
            <ul class="list-unstyled mb-0">
                @foreach ($reports as $incident)
                    <li class="queue-item" data-queue-item="{{ $incident->id }}">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <a href="{{ route('incidents.show', $incident) }}" class="report-link">{{ $incident->disasterType->name }}</a>
                                <span class="text-muted">{{ $incident->wherePhrase() }}</span>
                            </div>
                            @include('partials.severity-badge', ['severity' => $incident->severity])
                        </div>
                        <p class="queue-description">{{ Str::limit($incident->description, 160) }}</p>
                        <p class="report-meta">
                            Waiting {{ $incident->created_at->diffForHumans(null, true) }}.
                            Sent by {{ $incident->reporter->name }}.
                            @if ($incident->media_count > 0)
                                <i class="bi bi-paperclip" aria-hidden="true"></i>
                                {{ $incident->media_count }} {{ Str::plural('file', $incident->media_count) }}.
                            @endif
                            @if ($incident->hasRoughLocation())
                                <span class="text-warning-emphasis">Rough location.</span>
                            @endif
                        </p>
                        <a href="{{ route('incidents.show', $incident) }}" class="btn btn-sm btn-dark mt-2" data-queue-action>Review report #{{ $incident->id }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <div class="mt-3">{{ $reports->links() }}</div>
@endsection
