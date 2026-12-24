@extends('layouts.app')

@section('title', 'Department dashboard')

@section('content')
    @php
        $lead = 'Department officer dashboard: '.($department?->name ?? 'no department assigned yet').'. '.match ($waitingCount) {
            0 => 'No incident is waiting for a team.',
            1 => '1 incident needs a team.',
            default => $waitingCount.' incidents need a team.',
        };
    @endphp

    {{--
    | Live: the top band and its ring, the numbers, the chart and the list refresh when incidents
    | arrive or move, and when teams are sent or released; the alerts and announcements when the
    | officer gets a new one (their own notification channel).
    --}}
    <div data-live-refresh="{{ $department ? 'departments.'.$department->id : '' }} App.Models.User.{{ auth()->id() }}"
         data-live-events="incident.routed status.changed teams.changed notification">
    <div data-live-part="hero">
        <x-hero :title="App\Support\Greeting::text().', '.auth()->user()->name" :lead="$lead">
            <a href="{{ route('department.incidents.index') }}" class="btn btn-accent">
                <i class="bi bi-list-task" aria-hidden="true"></i> Open incidents
            </a>
            <a href="{{ route('department.teams.index') }}" class="btn btn-ghost-light">
                <i class="bi bi-people" aria-hidden="true"></i> Teams
            </a>
            <x-slot:aside>
                @include('dashboard.partials.ring', ['ring' => $withTeam, 'word' => 'have a team',
                    'caption' => $withTeam['done'].' of '.$withTeam['total'].' open incidents', 'empty' => 'No open incidents'])
            </x-slot:aside>
        </x-hero>
    </div>

    <div class="row row-cols-1 row-cols-md-3 g-3 mb-4" data-live-part="stats">
        @include('partials.stat', ['label' => 'Incidents that need a team', 'value' => $waitingCount, 'icon' => 'hourglass-split', 'colour' => 'warning',
            'note' => $waitingCount === 0 ? 'Nothing waiting' : 'Most serious first in the list below'])
        @include('partials.stat', ['label' => 'Incidents being responded to', 'value' => $respondingCount, 'icon' => 'truck', 'colour' => 'danger',
            'note' => 'A team is sent, or the area is evacuated or under control'])
        @include('partials.stat', ['label' => 'Teams available', 'value' => $availableTeams.' of '.$totalTeams, 'icon' => 'people', 'colour' => 'success',
            'meter' => $totalTeams === 0 ? 0 : $availableTeams / $totalTeams * 100])
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="mb-4" data-live-part="week">
                @include('dashboard.partials.week-chart', ['title' => 'Incidents sent to your department', 'what' => 'incidents'])
            </div>

            <section class="panel" aria-labelledby="needs-team-title" data-live-part="needs-team">
                <div class="panel-head">
                    <h2 id="needs-team-title" class="panel-title">Needs a team</h2>
                </div>
                @if ($waiting->isEmpty())
                    <p class="text-muted mb-0">Nothing is waiting. Verified incidents for your department appear here.</p>
                @else
                    <ul class="list-unstyled mb-0">
                        @foreach ($waiting as $incident)
                            <li class="queue-item">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <a href="{{ route('incidents.show', $incident) }}" class="report-link">{{ $incident->disasterType->name }}</a>
                                        <span class="text-muted">{{ $incident->wherePhrase() }}</span>
                                    </div>
                                    @include('partials.severity-badge', ['severity' => $incident->severity])
                                </div>
                                <p class="report-meta">Verified {{ $incident->verified_at?->diffForHumans() ?? 'recently' }}.</p>
                            </li>
                        @endforeach
                    </ul>
                    @if ($waitingCount > $waiting->count())
                        <p class="small mt-3 mb-0"><a href="{{ route('department.incidents.index') }}">See all {{ $waitingCount }}</a></p>
                    @endif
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
    </div>
@endsection
