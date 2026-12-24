@extends('layouts.app')

@section('title', 'Alerts')

@section('content')
    <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <h1 class="page-title mb-1">Alerts</h1>
            <p class="text-muted mb-0">
                @if (auth()->user()->role === \App\Enums\Role::Civilian)
                    Warnings about verified incidents near your home, and updates on your reports. Newest first.
                @else
                    Warnings about verified incidents near your home, updates on your reports, messages on the incidents you are working on, incidents shared with your department, and announcements. Newest first.
                @endif
            </p>
        </div>
        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('alerts.read-all') }}">
                @csrf
                <button type="submit" class="btn btn-outline-dark">
                    <i class="bi bi-check2-all" aria-hidden="true"></i> Mark all as read ({{ $unreadCount }})
                </button>
            </form>
        @endif
    </header>

    @if (config('webpush.vapid.public_key'))
        {{--
        | Alerts on this device (FR-30). Hidden until resources/js/push.js has checked what this
        | browser can do; then it shows one of: on, off, blocked or not supported.
        --}}
        <section class="panel push-panel mb-4" data-push data-push-key="{{ config('webpush.vapid.public_key') }}" hidden>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="push-text">
                    <h2 class="panel-title mb-1"><i class="bi bi-phone-vibrate" aria-hidden="true"></i> Alerts on this device</h2>
                    <p class="mb-0" data-push-status aria-live="polite"></p>
                </div>
                <button type="button" class="btn btn-dark" data-push-button hidden>Turn on</button>
            </div>
        </section>
    @endif

    @unless ($user->hasCoordinates())
        <p class="location-warning mb-4">
            <i class="bi bi-house-exclamation" aria-hidden="true"></i>
            Add your home location on your <a href="{{ route('profile.edit') }}">profile page</a>, so DMEAS can warn you about incidents near it.
        </p>
    @endunless

    @if ($notifications->isEmpty())
        <section class="panel">
            <p class="mb-0 text-muted">
                No alerts yet. When a verified incident is near your home, it appears here straight away,
                and you also get an email and a text message.
            </p>
        </section>
    @else
        <ul class="list-unstyled mb-0">
            @foreach ($notifications as $note)
                @include('alerts.partials.item', ['note' => $note, 'data' => $note->data])
            @endforeach
        </ul>
        <div class="mt-3">{{ $notifications->links() }}</div>
    @endif
@endsection
