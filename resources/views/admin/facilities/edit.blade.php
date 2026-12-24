@extends('layouts.app')

@section('title', 'Edit '.$facility->name)

@section('content')
    <a href="{{ route('admin.places.index') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> Shelters, hospitals and routes</a>
    <h1 class="page-title mt-2 mb-1">{{ $facility->name }}</h1>
    <p class="text-muted mb-4">{{ $facility->type->label() }} in {{ $facility->district }}.</p>

    <div class="row g-4">
        <div class="col-lg-9">
            <form method="POST" action="{{ route('admin.facilities.update', $facility) }}" class="panel" novalidate>
                @method('PUT')
                @include('admin.facilities.partials.form')
                <button type="submit" class="btn btn-dark">Save changes</button>
            </form>
        </div>
        <div class="col-lg-3">
            <section class="panel" aria-labelledby="remove-title">
                <h2 id="remove-title" class="panel-title">Remove</h2>
                <p class="small text-muted">It disappears from the map and from "Nearest help" for everyone.</p>
                <form method="POST" action="{{ route('admin.facilities.destroy', $facility) }}"
                      data-confirm="Remove {{ $facility->name }} from the map? This can't be undone.">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger w-100">Remove {{ strtolower($facility->type->label()) }}</button>
                </form>
            </section>
        </div>
    </div>
@endsection
