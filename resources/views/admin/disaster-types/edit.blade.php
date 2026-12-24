@extends('layouts.app')

@section('title', 'Alert settings')

@section('content')
    <a href="{{ route('dashboard') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> Dashboard</a>
    <h1 class="page-title mt-2 mb-1">Alert settings</h1>
    <p class="text-muted mb-4">
        When a report is verified, everyone whose home is inside its disaster type's radius gets an alert
        with this safety advice. A change applies to alerts sent from now on.
    </p>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ implode(' ', $errors->all()) }} Nothing was saved.</div>
    @endif

    <form method="POST" action="{{ route('admin.disaster-types.update') }}" novalidate>
        @csrf
        @method('PUT')

        @foreach ($types as $type)
            @php($radiusKey = "types.{$type->id}.alert_radius_km")
            @php($adviceKey = "types.{$type->id}.safety_instructions")
            <section class="panel mb-3" aria-labelledby="type-{{ $type->id }}">
                <div class="row g-3">
                    <div class="col-md-3">
                        <h2 id="type-{{ $type->id }}" class="panel-title mb-2">
                            <i class="bi bi-{{ $type->icon() }}" aria-hidden="true"></i> {{ $type->name }}
                        </h2>
                        <label for="radius-{{ $type->id }}" class="form-label small">Alert radius</label>
                        <div class="input-group">
                            <input type="number" step="0.5" min="0.5" max="50" id="radius-{{ $type->id }}"
                                   name="types[{{ $type->id }}][alert_radius_km]"
                                   value="{{ old($radiusKey, (float) $type->alert_radius_km) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has($radiusKey)])>
                            <span class="input-group-text">km</span>
                        </div>
                    </div>
                    <div class="col-md-9">
                        <label for="advice-{{ $type->id }}" class="form-label small">Safety advice sent with the alert</label>
                        <textarea id="advice-{{ $type->id }}" name="types[{{ $type->id }}][safety_instructions]" rows="3" maxlength="500"
                                  @class(['form-control', 'is-invalid' => $errors->has($adviceKey)])>{{ old($adviceKey, $type->safety_instructions) }}</textarea>
                    </div>
                </div>
            </section>
        @endforeach

        <button type="submit" class="btn btn-dark">Save alert settings</button>
    </form>
@endsection
