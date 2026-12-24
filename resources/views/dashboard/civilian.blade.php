@extends('layouts.app')

@section('title', 'My dashboard')

@section('content')
    @php
        $user = auth()->user();
        $nearest = $nearby->first();
    @endphp

    <x-hero :title="App\Support\Greeting::text().', '.Str::before($user->name, ' ')"
            :lead="'Civilian dashboard for '.($user->district ?? 'your').' district. If you see an emergency, report it here so officers can act on it.'">
        @include('partials.report-button')
    </x-hero>

    {{--
    | The parts below refresh by themselves when this person gets an alert or an update (live.js,
    | section 6): the unread box, "Am I safe?" and the progress of their reports. They also refresh
    | when the map changes (8.3): an incident changes stage, or an admin edits a shelter or
    | hospital (8.5), so "Am I safe?" and "Nearest help" never go out of date.
    --}}
    <div data-live-refresh="App.Models.User.{{ $user->id }} map" data-live-events="notification map.changed">

    {{-- Alerts that arrived while this person was offline (FR-27). --}}
    <div data-live-part="unread">
    @if ($unreadAlerts > 0)
        <div class="alert alert-danger d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4" role="alert">
            <span>
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                You have {{ $unreadAlerts }} unread {{ Str::plural('alert', $unreadAlerts) }} about incidents near your home.
            </span>
            <a href="{{ route('alerts.index') }}" class="btn btn-sm btn-dark">Open alerts</a>
        </div>
    @endif
    </div>

    {{-- 1. The answer to "Am I safe?" comes first. Its colour shows the state. --}}
    <div data-live-part="safety">
    @if (! $hasHome)
        <section class="safety-status is-unknown mb-4" aria-labelledby="safety-title">
            <i class="bi bi-house-exclamation safety-icon" aria-hidden="true"></i>
            <div class="flex-grow-1">
                <h2 id="safety-title" class="safety-title">Add your home location to see emergencies near you</h2>
                <p class="mb-0">We use it to check for verified incidents within {{ $radiusKm }} km of your home.</p>
            </div>
            <a href="{{ route('profile.edit') }}" class="btn btn-dark align-self-center">Add home location</a>
        </section>
    @elseif ($nearby->isEmpty())
        <section class="safety-status is-clear mb-4" aria-labelledby="safety-title">
            <i class="bi bi-shield-check safety-icon" aria-hidden="true"></i>
            <div class="flex-grow-1">
                <h2 id="safety-title" class="safety-title">No active emergencies near your home</h2>
                <p class="mb-0">Checked against incidents verified by officers within {{ $radiusKm }} km of your home.</p>
            </div>
        </section>
    @else
        <section class="safety-status is-alert mb-4" aria-labelledby="safety-title">
            <i class="bi bi-exclamation-triangle-fill safety-icon" aria-hidden="true"></i>
            <div class="flex-grow-1">
                <h2 id="safety-title" class="safety-title">
                    {{ $nearby->count() }} active {{ Str::plural('emergency', $nearby->count()) }} within {{ $radiusKm }} km of your home
                </h2>
                <ul class="nearby-list list-unstyled mb-3">
                    @foreach ($nearby->take(3) as $incident)
                        <li>
                            <span class="fw-semibold">{{ $incident->disasterType->name }}</span>
                            {{ $incident->wherePhrase() }}
                            <span class="nearby-distance">{{ \App\Support\Distance::text($incident->distance_km) }} away</span>
                            @include('partials.status-badge', ['status' => $incident->status])
                        </li>
                    @endforeach
                </ul>
                @if ($nearest->disasterType->safety_instructions)
                    <p class="safety-advice mb-0">
                        <strong>What to do now:</strong> {{ $nearest->disasterType->safety_instructions }}
                    </p>
                @endif
            </div>
        </section>
    @endif
    </div>

    {{-- Three numbers for this person. Refresh live with the parts above. --}}
    <div class="row row-cols-1 row-cols-sm-3 g-3 mb-4" data-live-part="numbers">
        @include('partials.stat', ['label' => 'Emergencies near home', 'value' => $hasHome ? $nearby->count() : 'Not set', 'icon' => 'broadcast-pin',
            'colour' => $nearby->isNotEmpty() ? 'danger' : 'success', 'note' => $hasHome ? 'Within '.$radiusKm.' km, verified by officers' : 'Add your home location'])
        @include('partials.stat', ['label' => 'Reports you sent', 'value' => $myReportsCount, 'icon' => 'journal-text', 'colour' => 'primary', 'note' => 'Since you joined'])
        @include('partials.stat', ['label' => 'Still being handled', 'value' => $myOpenCount, 'icon' => 'hourglass-split', 'colour' => 'warning', 'note' => 'Follow each one in My reports'])
    </div>

    <div class="row g-4">
        {{-- On a phone this column comes first: numbers and nearest help matter most in an emergency. --}}
        <div class="col-lg-4 order-lg-2">
            <section class="panel mb-4" aria-labelledby="hotlines-title">
                <h2 id="hotlines-title" class="panel-title">Emergency numbers</h2>
                <ul class="hotline-list list-unstyled mb-0">
                    @foreach ($hotlines as $hotline)
                        <li>
                            <a href="tel:{{ $hotline['number'] }}" class="hotline">
                                <span class="hotline-number">{{ $hotline['number'] }}</span>
                                <span class="hotline-name">{{ $hotline['name'] }}</span>
                                <i class="bi bi-telephone" aria-hidden="true"></i>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="panel" aria-labelledby="help-title" data-live-part="help">
                <h2 id="help-title" class="panel-title">Nearest help</h2>
                @include('partials.nearest-place', ['label' => 'Shelter', 'icon' => 'house-heart', 'place' => $nearestShelter])
                @include('partials.nearest-place', ['label' => 'Hospital', 'icon' => 'hospital', 'place' => $nearestHospital])
            </section>
        </div>

        <div class="col-lg-8 order-lg-1">
            <section class="panel" aria-labelledby="reports-title">
                <div data-live-part="reports">
                <div class="panel-head">
                    <h2 id="reports-title" class="panel-title">My reports</h2>
                    <span class="text-muted small">{{ $myReportsCount }} sent, {{ $myOpenCount }} still open</span>
                </div>

                @if ($recentReports->isEmpty())
                    <p class="text-muted mb-0">
                        You haven't reported anything yet. When you see an emergency, report it here so officers can act on it.
                    </p>
                @else
                    <ul class="list-unstyled mb-0">
                        @foreach ($recentReports as $incident)
                            @include('partials.report-item', ['incident' => $incident])
                        @endforeach
                    </ul>

                    @if ($myReportsCount > $recentReports->count())
                        <p class="small mt-3 mb-0"><a href="{{ route('incidents.index') }}">See all {{ $myReportsCount }} reports</a></p>
                    @endif
                @endif
                </div>
            </section>
        </div>
    </div>

    </div>{{-- data-live-refresh --}}
@endsection
