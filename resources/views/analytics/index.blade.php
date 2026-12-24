@extends('layouts.app')

@section('title', 'Analytics')

@use('App\Support\Duration')
@use('Illuminate\Support\Str')

@php
    $periodName = strtolower($periods[$period]);
    $topDistricts = $districts->take(10);
    $otherDistricts = $districts->slice(10);
@endphp

@section('content')
    <div class="analytics">
        <header class="mb-3">
            <h1 class="page-title mb-1">Analytics</h1>
            <p class="text-muted mb-0">
                Where and when incidents happen, how fast teams are sent, and how much team time they take.
                Rejected reports are not counted.
            </p>
        </header>

        {{-- One filter, above everything it changes (FR-52, FR-53, FR-55, FR-56). --}}
        <form method="GET" action="{{ route('analytics.index') }}" class="analytics-filter mb-4">
            <label for="period" class="fw-semibold">Period</label>
            <select id="period" name="period" class="form-select form-select-sm w-auto">
                @foreach ($periods as $value => $name)
                    <option value="{{ $value }}" @selected($period === $value)>{{ $name }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-sm btn-dark">Show</button>
            <span class="small text-muted">The monthly trend always shows the last 12 months.</span>
        </form>

        {{-- The headline numbers for the period. --}}
        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-4">
            @include('partials.stat', ['label' => 'Incidents, '.$periodName, 'value' => number_format($total), 'icon' => 'exclamation-triangle', 'colour' => 'danger'])
            @include('partials.stat', ['label' => 'Average time to send a team', 'value' => $response['average'] === null ? 'None yet' : Duration::text($response['average']), 'icon' => 'stopwatch', 'colour' => 'primary'])
            @include('partials.stat', ['label' => 'Teams sent', 'value' => number_format($resources['dispatches']), 'icon' => 'truck', 'colour' => 'success'])
            @include('partials.stat', ['label' => 'Team time spent', 'value' => $resources['dispatches'] === 0 ? 'None yet' : Duration::hours($resources['minutes']), 'icon' => 'hourglass-split', 'colour' => 'secondary'])
        </div>

        <div class="row g-4 mb-4">
            {{-- FR-52: by disaster type --}}
            <div class="col-lg-6">
                <section class="panel h-100" aria-labelledby="types-title">
                    <h2 id="types-title" class="panel-title">Incidents by type</h2>
                    <p class="small text-muted">{{ $periods[$period] }}: {{ number_format($total) }} in all.</p>
                    @if ($total === 0)
                        <p class="text-muted mb-0">No incidents in this period.</p>
                    @else
                        @include('analytics.partials.bars', [
                            'label' => 'Incidents by type',
                            'rows' => $byType->map(fn ($row) => [
                                'label' => $row['label'],
                                'value' => $row['count'],
                                'text' => number_format($row['count']),
                                'detail' => $row['label'].': '.$row['count'].' '.Str::plural('incident', $row['count']).' ('.round($row['count'] / $total * 100).'% of all)',
                            ]),
                        ])
                        <details class="chart-numbers">
                            <summary>Show the numbers</summary>
                            <table class="table table-sm mb-0">
                                <thead><tr><th scope="col">Type</th><th scope="col" class="text-end">Incidents</th><th scope="col" class="text-end">Share</th></tr></thead>
                                <tbody>
                                    @foreach ($byType as $row)
                                        <tr><td>{{ $row['label'] }}</td><td class="text-end">{{ $row['count'] }}</td><td class="text-end">{{ round($row['count'] / $total * 100) }}%</td></tr>
                                    @endforeach
                                </tbody>
                                <tfoot><tr><th scope="row">Total</th><th class="text-end">{{ $total }}</th><th class="text-end">100%</th></tr></tfoot>
                            </table>
                        </details>
                    @endif
                </section>
            </div>

            {{-- FR-52 and FR-56: by district, ranked, so the high-risk districts come first --}}
            <div class="col-lg-6">
                <section class="panel h-100" aria-labelledby="districts-title">
                    <h2 id="districts-title" class="panel-title">High-risk districts</h2>
                    <p class="small text-muted">Districts ranked by number of incidents. A tie goes to the one with more severe or critical incidents.</p>
                    @if ($districts->isEmpty())
                        <p class="text-muted mb-0">No incidents in this period.</p>
                    @else
                        @include('analytics.partials.bars', [
                            'label' => 'Districts ranked by number of incidents',
                            'rows' => $topDistricts->map(fn ($row) => [
                                'label' => $row['rank'].'. '.$row['label'],
                                'value' => $row['count'],
                                'text' => number_format($row['count']),
                                'detail' => $row['label'].': '.$row['count'].' '.Str::plural('incident', $row['count']).', '.$row['severe'].' severe or critical',
                            ]),
                        ])
                        @if ($otherDistricts->isNotEmpty())
                            {{-- Not a bar: one bar for many districts together would look like the riskiest place. --}}
                            <p class="small text-muted mt-2 mb-0">
                                And {{ $otherDistricts->count() }} other {{ Str::plural('district', $otherDistricts->count()) }}
                                with {{ $otherDistricts->sum('count') }} {{ Str::plural('incident', $otherDistricts->sum('count')) }} between them. All are in the numbers below.
                            </p>
                        @endif
                        <details class="chart-numbers">
                            <summary>Show the numbers</summary>
                            <table class="table table-sm mb-0">
                                <thead><tr><th scope="col">Rank</th><th scope="col">District</th><th scope="col" class="text-end">Incidents</th><th scope="col" class="text-end">Severe or critical</th></tr></thead>
                                <tbody>
                                    @foreach ($districts as $row)
                                        <tr><td>{{ $row['rank'] }}</td><td>{{ $row['label'] }}</td><td class="text-end">{{ $row['count'] }}</td><td class="text-end">{{ $row['severe'] }}</td></tr>
                                    @endforeach
                                </tbody>
                                <tfoot><tr><th scope="row" colspan="2">Total</th><th class="text-end">{{ $districts->sum('count') }}</th><th class="text-end">{{ $districts->sum('severe') }}</th></tr></tfoot>
                            </table>
                        </details>
                    @endif
                </section>
            </div>
        </div>

        {{-- FR-54: the last 12 months, whatever the period filter says --}}
        <section class="panel mb-4" aria-labelledby="months-title">
            <h2 id="months-title" class="panel-title">Incidents per month</h2>
            <p class="small text-muted">
                Whole months, {{ $monthly->first()['label'] }} to {{ $monthly->last()['label'] }}:
                {{ number_format($monthly->sum('count')) }} in all.
            </p>
            @include('analytics.partials.months', ['months' => $monthly])
            @php
                $typesSeen = $monthly->flatMap(fn ($month) => array_keys($month['by_type']))->unique()->sort()->values();
            @endphp
            <details class="chart-numbers">
                <summary>Show the numbers, by type</summary>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Month</th>
                                @foreach ($typesSeen as $type)
                                    <th scope="col" class="text-end">{{ $type }}</th>
                                @endforeach
                                <th scope="col" class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($monthly as $month)
                                <tr>
                                    <th scope="row" class="fw-normal">{{ $month['label'] }}</th>
                                    @foreach ($typesSeen as $type)
                                        <td class="text-end">{{ $month['by_type'][$type] ?? 0 }}</td>
                                    @endforeach
                                    <td class="text-end fw-semibold">{{ $month['count'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </section>

        <div class="row g-4">
            {{-- FR-53: Reported to Emergency Response Dispatched, from the status history --}}
            <div class="col-lg-6">
                <section class="panel h-100" aria-labelledby="response-title">
                    <h2 id="response-title" class="panel-title">Average time to send a team, by department</h2>
                    <p class="small text-muted">From "Reported" to "Emergency Response Dispatched" in each report's history. Fastest first.</p>
                    @if ($response['departments']->isEmpty())
                        <p class="text-muted mb-0">No teams were sent for incidents in this period.</p>
                    @else
                        @include('analytics.partials.bars', [
                            'label' => 'Average time to send a team, by department',
                            'rows' => $response['departments']->map(fn ($row) => [
                                'label' => $row['label'],
                                'value' => $row['minutes'],
                                'text' => Duration::text($row['minutes']),
                                'detail' => $row['label'].': '.Duration::text($row['minutes']).' on average, over '.$row['count'].' '.Str::plural('incident', $row['count']),
                            ]),
                            'reference' => ['value' => $response['average'], 'label' => 'Average for all: '.Duration::text($response['average'])],
                        ])
                        <details class="chart-numbers">
                            <summary>Show the numbers</summary>
                            <table class="table table-sm mb-0">
                                <thead><tr><th scope="col">Department</th><th scope="col" class="text-end">Average</th><th scope="col" class="text-end">Incidents</th></tr></thead>
                                <tbody>
                                    @foreach ($response['departments'] as $row)
                                        <tr><td>{{ $row['label'] }}</td><td class="text-end">{{ Duration::text($row['minutes']) }}</td><td class="text-end">{{ $row['count'] }}</td></tr>
                                    @endforeach
                                </tbody>
                                <tfoot><tr><th scope="row">All departments</th><th class="text-end">{{ Duration::text($response['average']) }}</th><th class="text-end">{{ $response['count'] }}</th></tr></tfoot>
                            </table>
                        </details>
                    @endif
                </section>
            </div>

            {{-- FR-55: teams sent and time spent, from the dispatches table --}}
            <div class="col-lg-6">
                <section class="panel h-100" aria-labelledby="resources-title">
                    <h2 id="resources-title" class="panel-title">Team time per incident</h2>
                    @if ($resources['dispatches'] === 0)
                        <p class="text-muted mb-0">No teams were sent in this period.</p>
                    @else
                        <p class="small text-muted">
                            {{ $resources['dispatches'] }} {{ Str::plural('team', $resources['dispatches']) }} sent to
                            {{ $resources['incidents'] }} {{ Str::plural('incident', $resources['incidents']) }}:
                            {{ round($resources['dispatches'] / $resources['incidents'], 1) }} per incident, and
                            {{ Duration::text($resources['minutes'] / $resources['dispatches']) }} per team on average.
                            @if ($resources['still_working'] > 0)
                                {{ $resources['still_working'] }} still working: their time counts up to now.
                            @endif
                        </p>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <caption class="visually-hidden">The incidents that used the most team time</caption>
                                <thead><tr><th scope="col">Incident</th><th scope="col" class="text-end">Teams</th><th scope="col" class="text-end">Team time</th></tr></thead>
                                <tbody>
                                    @foreach ($resources['top'] as $row)
                                        <tr>
                                            <td>
                                                <a href="{{ route('incidents.show', $row['incident']) }}">{{ $row['label'] }}</a>
                                                @if ($row['still_working'] > 0)
                                                    <span class="badge text-bg-warning">Still working</span>
                                                @endif
                                            </td>
                                            <td class="text-end">{{ $row['teams'] }}</td>
                                            <td class="text-end text-nowrap">{{ Duration::text($row['minutes']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($resources['incidents'] > $resources['top']->count())
                            <p class="small text-muted mt-2 mb-0">The {{ $resources['top']->count() }} incidents that used the most team time, of {{ $resources['incidents'] }}.</p>
                        @endif
                    @endif
                </section>
            </div>
        </div>
    </div>
@endsection
