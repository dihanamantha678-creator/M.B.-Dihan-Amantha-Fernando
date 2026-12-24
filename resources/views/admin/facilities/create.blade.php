@extends('layouts.app')

@section('title', 'Add a shelter or hospital')

@section('content')
    <a href="{{ route('admin.places.index') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> Shelters, hospitals and routes</a>
    <h1 class="page-title mt-2 mb-1">Add a shelter or hospital</h1>
    <p class="text-muted mb-4">It appears on the map, and in "Nearest help", as soon as you add it.</p>

    <div class="row">
        <div class="col-lg-9">
            <form method="POST" action="{{ route('admin.facilities.store') }}" class="panel" novalidate>
                @include('admin.facilities.partials.form')
                <button type="submit" class="btn btn-dark">Add to the map</button>
            </form>
        </div>
    </div>
@endsection
