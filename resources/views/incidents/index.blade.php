@extends('layouts.app')

@section('title', 'My reports')

@section('content')
    <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <h1 class="page-title mb-1">My reports</h1>
            <p class="text-muted mb-0">Every report you have sent, newest first. Open one to see its full history.</p>
        </div>
        @can('create', App\Models\Incident::class)
            @include('partials.report-button', ['canReport' => true])
        @endcan
    </header>

    {{-- Refreshes by itself when one of these reports moves on (live.js, section 6). --}}
    <section class="panel" aria-label="Your reports"
             data-live-refresh="App.Models.User.{{ auth()->id() }}" data-live-events="notification">
        <div data-live-part="reports">
        @if ($reports->isEmpty())
            <p class="text-muted mb-0">
                You haven't reported anything yet. When you see an emergency, report it so officers can act on it.
            </p>
        @else
            <ul class="list-unstyled mb-0">
                @foreach ($reports as $incident)
                    @include('partials.report-item', ['incident' => $incident])
                @endforeach
            </ul>
        @endif
        </div>
    </section>

    <div class="mt-3">{{ $reports->links() }}</div>
@endsection
