@extends('layouts.app')

@section('title', 'Edit '.$user->name)

@section('content')
    @php $isSelf = auth()->user()->is($user); @endphp

    <a href="{{ route('admin.users.index') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> All users</a>
    <h1 class="page-title mt-2 mb-1">{{ $user->name }}</h1>
    <p class="text-muted mb-4">
        {{ $user->role->label() }}@if ($user->created_at), account created {{ $user->created_at->format('j M Y') }}@endif
    </p>

    <div class="row g-4">
        <div class="col-lg-8">
            <form method="POST" action="{{ route('admin.users.update', $user) }}" class="panel" novalidate>
                @method('PUT')
                @include('admin.users.partials.form', ['isSelf' => $isSelf])
                <button type="submit" class="btn btn-dark">Save changes</button>
            </form>
        </div>

        <div class="col-lg-4">
            <section class="panel" aria-labelledby="status-title">
                <h2 id="status-title" class="panel-title">Account status</h2>

                @if ($user->is_active)
                    <p class="mb-3"><span class="badge text-bg-light border">Active</span> This person can log in.</p>

                    @if ($isSelf)
                        <p class="small text-muted mb-0">You can't deactivate your own account.</p>
                    @else
                        {{-- A destructive action, so it is red and asks for confirmation (app.js). --}}
                        <form method="POST" action="{{ route('admin.users.deactivate', $user) }}"
                              data-confirm="Deactivate {{ $user->name }}? They will be logged out and won't be able to log in.">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-outline-danger">Deactivate account</button>
                        </form>
                        <p class="small text-muted mt-2 mb-0">Their reports and history are kept. You can reactivate the account later.</p>
                    @endif
                @else
                    <p class="mb-3"><span class="badge text-bg-secondary">Deactivated</span> This person can't log in.</p>
                    <form method="POST" action="{{ route('admin.users.reactivate', $user) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn btn-outline-dark">Reactivate account</button>
                    </form>
                @endif
            </section>
        </div>
    </div>
@endsection
