@extends('layouts.app')

@section('title', 'Announcements')

@section('content')
    <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <h1 class="page-title mb-1">Announcements</h1>
            <p class="text-muted mb-0">
                For all departments, and for yours. New ones stay highlighted until you open them. Newest first.
            </p>
        </div>
        @can('create', App\Models\Announcement::class)
            <a href="{{ route('announcements.create') }}" class="btn btn-dark">
                <i class="bi bi-megaphone" aria-hidden="true"></i> Send an announcement
            </a>
        @endcan
    </header>

    {{-- A new announcement arrives as this person's notification; the list then refreshes itself (live.js, section 6). --}}
    <div data-live-refresh="App.Models.User.{{ auth()->id() }}" data-live-events="notification">
        <div data-live-part="list">
            @if ($announcements->isEmpty())
                <section class="panel">
                    <p class="mb-0 text-muted">No announcements yet.</p>
                </section>
            @else
                <p class="report-meta mb-2">
                    @if ($newCount === 0)
                        You have opened all of them.
                    @else
                        {{ $newCount }} new {{ \Illuminate\Support\Str::plural('announcement', $newCount) }}.
                    @endif
                </p>
                <ul class="list-unstyled mb-0">
                    @foreach ($announcements as $announcement)
                        @include('announcements.partials.item')
                    @endforeach
                </ul>
                <div class="mt-3">{{ $announcements->links() }}</div>
            @endif
        </div>
    </div>
@endsection
