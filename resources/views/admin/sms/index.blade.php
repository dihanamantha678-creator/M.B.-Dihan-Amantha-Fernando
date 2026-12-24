@extends('layouts.app')

@section('title', 'SMS log')

@section('content')
    <a href="{{ route('dashboard') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> Dashboard</a>
    <h1 class="page-title mt-2 mb-1">SMS log</h1>
    <p class="text-muted mb-4">
        DMEAS has no SMS gateway, so each text message is recorded here instead of being sent (FR-26).
        Newest first.
    </p>

    <section class="panel p-0" aria-label="Text messages">
        @if ($messages->isEmpty())
            <p class="text-muted p-4 mb-0">No text messages yet. They are recorded when an alert goes to people with a phone number.</p>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0 user-table">
                    <thead>
                        <tr>
                            <th scope="col">Sent</th>
                            <th scope="col">To</th>
                            <th scope="col">Message</th>
                            <th scope="col">Incident</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($messages as $sms)
                            <tr>
                                <td class="text-nowrap">{{ $sms->created_at->format('j M, g:i A') }}</td>
                                <td>
                                    {{ $sms->user?->name ?? 'Deleted user' }}
                                    <span class="d-block small text-muted">{{ $sms->phone }}</span>
                                </td>
                                <td>{{ $sms->message }}</td>
                                <td>
                                    @if ($sms->alert)
                                        <a href="{{ route('incidents.show', $sms->alert->incident_id) }}">#{{ $sms->alert->incident_id }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <div class="mt-3">{{ $messages->links() }}</div>
@endsection
