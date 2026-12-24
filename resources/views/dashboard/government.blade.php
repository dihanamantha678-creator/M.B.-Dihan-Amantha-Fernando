@extends('layouts.app')

@section('title', 'Government officer dashboard')

@section('content')
    @php
        $oldest = $awaiting->first();
        $lead = 'Government officer dashboard. '.match ($awaitingCount) {
            0 => 'No reports are waiting for you to check.',
            1 => '1 report is waiting for you to check.',
            default => $awaitingCount.' reports are waiting for you to check.',
        };
    @endphp

    <x-hero :title="App\Support\Greeting::text().', '.auth()->user()->name" :lead="$lead">
        <a href="{{ route('verification.index') }}" class="btn btn-accent">
            <i class="bi bi-clipboard-check" aria-hidden="true"></i> Open verification queue
        </a>
        <a href="{{ route('analytics.index') }}" class="btn btn-ghost-light">
            <i class="bi bi-graph-up" aria-hidden="true"></i> Analytics
        </a>
        <x-slot:aside>
            @include('dashboard.partials.ring', ['ring' => $checked, 'word' => 'checked',
                'caption' => $checked['done'].' of '.$checked['total'].' reports this month', 'empty' => 'No reports this month yet'])
        </x-slot:aside>
    </x-hero>

    <div class="row row-cols-1 row-cols-md-3 g-3 mb-4">
        @include('partials.stat', ['label' => 'Reports waiting for verification', 'value' => $awaitingCount, 'icon' => 'hourglass-split', 'colour' => 'warning',
            'note' => $oldest ? 'Oldest sent '.$oldest->created_at->diffForHumans() : 'All checked'])
        @include('partials.stat', ['label' => 'Active verified incidents', 'value' => $activeCount, 'icon' => 'exclamation-octagon', 'colour' => 'danger',
            'note' => 'Verified and not closed yet'])
        @include('partials.stat', ['label' => 'Incidents this month', 'value' => $thisMonthCount, 'icon' => 'calendar3', 'colour' => 'primary',
            'note' => $week->sum('count').' in the last 7 days'])
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            @include('dashboard.partials.week-chart', ['title' => 'Reports this week', 'what' => 'reports'])
        </div>
        <div class="col-lg-4">
            <section class="panel h-100" aria-labelledby="stages-title">
                <div class="panel-head">
                    <h2 id="stages-title" class="panel-title">Open incidents by stage</h2>
                </div>
                @include('dashboard.partials.meter-list', ['rows' => $byStage])
            </section>
        </div>
    </div>

    {{-- Live: a new announcement or alert arrives as this person's notification, and these panels refresh themselves. --}}
    <div class="row g-4" data-live-refresh="App.Models.User.{{ auth()->id() }}" data-live-events="notification">
        <div class="col-lg-8">
            <section class="panel mb-4" aria-labelledby="handling-title">
                <div class="panel-head">
                    <h2 id="handling-title" class="panel-title">Active incidents</h2>
                    <a href="{{ route('map.index') }}" class="btn btn-sm btn-outline-dark"><i class="bi bi-map" aria-hidden="true"></i> Map</a>
                </div>
                @if ($handling->isEmpty())
                    <p class="text-muted mb-0">No verified incidents are open right now.</p>
                @else
                    <ul class="list-unstyled mb-0">
                        @foreach ($handling as $incident)
                            <li class="queue-item">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <a href="{{ route('incidents.show', $incident) }}" class="report-link">#{{ $incident->id }} {{ $incident->disasterType->name }}</a>
                                        <span class="text-muted">{{ $incident->wherePhrase() }}</span>
                                    </div>
                                    @include('partials.severity-badge', ['severity' => $incident->severity])
                                </div>
                                <p class="report-meta mt-1">
                                    @include('partials.status-badge', ['status' => $incident->status])
                                    Verified {{ $incident->verified_at?->diffForHumans() ?? 'recently' }}.
                                </p>
                            </li>
                        @endforeach
                    </ul>
                    @if ($activeCount > $handling->count())
                        <p class="small mt-3 mb-0">Showing the {{ $handling->count() }} most serious of {{ $activeCount }}.</p>
                    @endif
                @endif
            </section>

            <section class="panel" aria-labelledby="waiting-title">
                <div class="panel-head">
                    <h2 id="waiting-title" class="panel-title">Oldest reports waiting for verification</h2>
                </div>
                @if ($awaiting->isEmpty())
                    <p class="text-muted mb-0">Nothing is waiting for verification.</p>
                @else
                    <ul class="list-unstyled mb-0">
                        @foreach ($awaiting as $incident)
                            <li class="queue-item d-flex justify-content-between align-items-start gap-2">
                                <span>
                                    <a href="{{ route('incidents.show', $incident) }}" class="report-link">{{ $incident->disasterType->name }}</a>
                                    <span class="text-muted">{{ $incident->wherePhrase() }}</span>
                                    <span class="report-meta d-block">Sent by {{ $incident->reporter->name }} {{ $incident->created_at->diffForHumans() }}</span>
                                </span>
                                @include('partials.severity-badge', ['severity' => $incident->severity])
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div class="col-lg-4">
            @include('dashboard.partials.latest-alerts')
            <div class="mt-4">
                @include('dashboard.partials.announcements')
            </div>
        </div>
    </div>
@endsection
