@extends('layouts.app')

@section('title', 'Shelters, hospitals and routes')

@section('content')
    <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <h1 class="page-title mb-1">Shelters, hospitals and routes</h1>
            <p class="text-muted mb-0">Everything here is on the map for everyone. Changes show on open maps straight away.</p>
        </div>
        <a href="{{ route('map.index') }}" class="btn btn-outline-dark">
            <i class="bi bi-map" aria-hidden="true"></i> Open the map
        </a>
    </header>

    {{-- Shelters and hospitals (FR-47) --}}
    <section class="panel p-0 mb-4" aria-labelledby="facilities-title">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-3">
            <h2 id="facilities-title" class="panel-title mb-0">Shelters and hospitals ({{ $facilities->count() }})</h2>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.facilities.create', ['type' => 'shelter']) }}" class="btn btn-sm btn-dark">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Add a shelter
                </a>
                <a href="{{ route('admin.facilities.create', ['type' => 'hospital']) }}" class="btn btn-sm btn-dark">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Add a hospital
                </a>
            </div>
        </div>

        @if ($facilities->isEmpty())
            <p class="text-muted px-3 pb-3 mb-0">There are no shelters or hospitals yet. Add the first one above.</p>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0 user-table">
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Type</th>
                            <th scope="col">District</th>
                            <th scope="col">Run by</th>
                            <th scope="col">Capacity</th>
                            <th scope="col">Phone</th>
                            <th scope="col"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($facilities as $facility)
                            <tr>
                                <td>
                                    <span class="fw-semibold">{{ $facility->name }}</span>
                                    @if ($facility->address)
                                        <span class="d-block small text-muted">{{ $facility->address }}</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="d-inline-flex align-items-center gap-2">
                                        <span class="map-place is-{{ $facility->type->value }} is-key" aria-hidden="true">
                                            <i class="bi {{ $facility->type->value === 'shelter' ? 'bi-house-heart-fill' : 'bi-hospital-fill' }}"></i>
                                        </span>
                                        {{ $facility->type->label() }}
                                    </span>
                                </td>
                                <td>{{ $facility->district }}</td>
                                <td>{{ $facility->department?->name }}</td>
                                <td>{{ $facility->capacity ? number_format($facility->capacity).' people' : '' }}</td>
                                <td>{{ $facility->phone }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('map.index', ['focus' => 'place-'.$facility->id]) }}" class="btn btn-sm btn-link">
                                        On the map<span class="visually-hidden">: {{ $facility->name }}</span>
                                    </a>
                                    <a href="{{ route('admin.facilities.edit', $facility) }}" class="btn btn-sm btn-outline-dark">
                                        Edit<span class="visually-hidden"> {{ $facility->name }}</span>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{-- Evacuation routes (FR-50) --}}
    <section class="panel p-0" aria-labelledby="routes-title">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-3">
            <h2 id="routes-title" class="panel-title mb-0">Evacuation routes ({{ $routes->count() }})</h2>
            <a href="{{ route('admin.evacuation-routes.create') }}" class="btn btn-sm btn-dark">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Add a route
            </a>
        </div>

        @if ($routes->isEmpty())
            <p class="text-muted px-3 pb-3 mb-0">There are no evacuation routes yet. Add the first one above.</p>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0 user-table">
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">District</th>
                            <th scope="col">Ends at</th>
                            <th scope="col">Planned by</th>
                            <th scope="col">Length</th>
                            <th scope="col"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($routes as $evacuationRoute)
                            <tr>
                                <td>
                                    <span class="fw-semibold">{{ $evacuationRoute->name }}</span>
                                    @if ($evacuationRoute->description)
                                        <span class="d-block small text-muted">{{ $evacuationRoute->description }}</span>
                                    @endif
                                </td>
                                <td>{{ $evacuationRoute->district }}</td>
                                <td>{{ $evacuationRoute->destination?->name ?? 'Open ground' }}</td>
                                <td>{{ $evacuationRoute->department?->name }}</td>
                                <td class="text-nowrap">{{ \App\Support\Distance::text($evacuationRoute->lengthKm()) }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('map.index', ['focus' => 'route-'.$evacuationRoute->id]) }}" class="btn btn-sm btn-link">
                                        On the map<span class="visually-hidden">: {{ $evacuationRoute->name }}</span>
                                    </a>
                                    <a href="{{ route('admin.evacuation-routes.edit', $evacuationRoute) }}" class="btn btn-sm btn-outline-dark">
                                        Edit<span class="visually-hidden"> {{ $evacuationRoute->name }}</span>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
