@extends('layouts.app')

@section('title', 'Incident history')

@section('content')
    @php($f = $search->filters)

    <header class="mb-4">
        <h1 class="page-title mb-1">Incident history</h1>
        <p class="text-muted mb-0">Every incident reported to DMEAS, newest first. Filter the list, then download it as a CSV file or a PDF report.</p>
    </header>

    {{-- Filters use GET, so a search has its own address: it survives a refresh and can be shared (FR-57). --}}
    <form method="GET" action="{{ route('history.index') }}" class="panel mb-4 history-filter" role="search" aria-label="Filter incidents" data-drop-empty>
        <div class="row g-3 align-items-end">
            <div class="col-sm-6 col-lg-2">
                <label for="from" class="form-label">From</label>
                <input type="date" id="from" name="from" value="{{ $f['from'] ?? '' }}" max="{{ now()->toDateString() }}"
                       @class(['form-control', 'is-invalid' => $errors->has('from')]) aria-describedby="dates-help">
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="to" class="form-label">To</label>
                <input type="date" id="to" name="to" value="{{ $f['to'] ?? '' }}" max="{{ now()->toDateString() }}"
                       @class(['form-control', 'is-invalid' => $errors->has('to')]) aria-describedby="dates-help">
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="type" class="form-label">Disaster type</label>
                <select id="type" name="type" @class(['form-select', 'is-invalid' => $errors->has('type')])>
                    <option value="">All types</option>
                    @foreach ($disasterTypes as $type)
                        <option value="{{ $type->id }}" @selected(($f['type'] ?? '') == $type->id)>{{ $type->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="district" class="form-label">District</label>
                <select id="district" name="district" @class(['form-select', 'is-invalid' => $errors->has('district')])>
                    <option value="">All districts</option>
                    @foreach ($districts as $district)
                        <option value="{{ $district }}" @selected(($f['district'] ?? '') === $district)>{{ $district }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="status" class="form-label">Stage</label>
                <select id="status" name="status" @class(['form-select', 'is-invalid' => $errors->has('status')])>
                    <option value="">All stages</option>
                    @foreach ($stages as $stage)
                        <option value="{{ $stage->value }}" @selected(($f['status'] ?? '') === $stage->value)>{{ $stage->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="q" class="form-label">Search</label>
                <input type="search" id="q" name="q" value="{{ $f['q'] ?? '' }}" maxlength="100" placeholder="Place or #221"
                       @class(['form-control', 'is-invalid' => $errors->has('q')]) aria-describedby="q-help">
            </div>
        </div>

        <p class="form-text mb-0 mt-2" id="dates-help">
            Dates are when the incident was reported. <span id="q-help">Search looks in the place and the description, or finds a report by its number.</span>
        </p>

        @if ($errors->any())
            <ul class="text-danger small mt-2 mb-0" role="alert">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif

        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
            <button type="submit" class="btn btn-dark"><i class="bi bi-search" aria-hidden="true"></i> Search</button>
            @if ($search->isFiltered() || $errors->any())
                <a href="{{ route('history.index') }}" class="btn btn-outline-dark">Clear filters</a>
            @endif
        </div>
    </form>

    <section class="panel p-0" aria-labelledby="results-title">
        <div class="history-results-head">
            <h2 id="results-title" class="panel-title mb-0">
                {{ number_format($incidents->total()) }} {{ Str::plural('incident', $incidents->total()) }}
                <span class="text-muted fw-normal fs-6">{{ $search->isFiltered() ? 'match these filters' : 'in all' }}</span>
            </h2>
            {{-- FR-58 and FR-59: the same filters, so a download holds exactly the incidents listed here. --}}
            @if ($incidents->total() > 0)
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('history.csv', $f) }}" class="btn btn-sm btn-outline-dark">
                        <i class="bi bi-filetype-csv" aria-hidden="true"></i> Download CSV
                    </a>
                    <a href="{{ route('history.pdf', $f) }}" class="btn btn-sm btn-outline-dark">
                        <i class="bi bi-filetype-pdf" aria-hidden="true"></i> Download PDF
                    </a>
                </div>
            @endif
        </div>

        @if ($incidents->isEmpty())
            <p class="text-muted px-4 pb-4 mb-0">
                No incidents match these filters. Try fewer filters, or <a href="{{ route('history.index') }}">clear them</a>.
            </p>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0 user-table history-table">
                    <caption class="visually-hidden">Incidents, newest first</caption>
                    <thead>
                        <tr>
                            <th scope="col">Report</th>
                            <th scope="col">Reported</th>
                            <th scope="col">Type</th>
                            <th scope="col">Severity</th>
                            <th scope="col">Place</th>
                            <th scope="col">Stage</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($incidents as $incident)
                            <tr>
                                <td><a href="{{ route('incidents.show', $incident) }}" class="fw-semibold">#{{ $incident->id }}</a></td>
                                <td class="text-nowrap">
                                    <time datetime="{{ $incident->created_at->toIso8601String() }}">{{ $incident->created_at->format('j M Y, g:i A') }}</time>
                                </td>
                                <td>{{ $incident->disasterType->name }}</td>
                                <td>@include('partials.severity-badge', ['severity' => $incident->severity])</td>
                                <td>{{ $incident->placeName() }}</td>
                                <td>@include('partials.status-badge', ['status' => $incident->status])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <div class="mt-3">{{ $incidents->links() }}</div>
@endsection
