@extends('layouts.guest')

@section('title', 'Log in')

@section('content')
    <h1 class="auth-title">Welcome back</h1>
    <p class="auth-lead">Log in to report, follow and respond to emergencies.</p>

    {{-- data-busy: while the form is sending, the button says so and can't be pressed twice (resources/js/app.js). --}}
    <form method="POST" action="{{ route('login') }}" novalidate data-busy>
        @csrf

        <x-auth-field name="email" type="email" label="Email" icon="envelope" :value="old('email')"
                      autocomplete="username" autofocus />
        <x-auth-field name="password" type="password" label="Password" icon="lock" :toggle="true"
                      autocomplete="current-password" />

        <div class="auth-row">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="remember" name="remember" value="1">
                <label class="form-check-label" for="remember">Keep me logged in</label>
            </div>
            <a href="{{ route('password.request') }}">Forgot your password?</a>
        </div>

        <button type="submit" class="btn btn-dark btn-lg w-100 btn-auth">
            <span data-busy-text="Logging in...">Log in</span>
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </button>
    </form>

    {{-- Someone in danger may not be able to log in: the emergency numbers are one tap away. --}}
    <div class="auth-divider"><span>In an emergency, call now</span></div>
    <ul class="hotline-grid">
        @foreach (config('dmeas.hotlines') as $hotline)
            <li>
                <a href="tel:{{ $hotline['number'] }}" class="hotline-chip">
                    <span class="hotline-chip-number">{{ $hotline['number'] }}</span>
                    <span class="hotline-chip-name">{{ $hotline['name'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    <p class="auth-switch">New here? <a href="{{ route('register') }}">Create a civilian account</a></p>
@endsection
