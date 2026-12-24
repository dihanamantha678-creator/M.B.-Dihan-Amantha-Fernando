@extends('layouts.app')

@section('title', 'Add an evacuation route')

@section('content')
    <a href="{{ route('admin.places.index') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> Shelters, hospitals and routes</a>
    <h1 class="page-title mt-2 mb-1">Add an evacuation route</h1>
    <p class="text-muted mb-4">It appears on the map as soon as you add it, and incidents near it link to it.</p>

    <div class="row">
        <div class="col-lg-9">
            <form method="POST" action="{{ route('admin.evacuation-routes.store') }}" class="panel" novalidate>
                @include('admin.evacuation-routes.partials.form')
                <button type="submit" class="btn btn-dark">Add to the map</button>
            </form>
        </div>
    </div>
@endsection
