@extends('layouts.guest')

@section('title', 'Forgot password')

@section('content')
    <h1 class="auth-title">Forgot your password?</h1>
    <p class="auth-lead">Enter your email and we will send you a link to choose a new password.</p>

    <form method="POST" action="{{ route('password.email') }}" novalidate data-busy>
        @csrf

        <x-auth-field name="email" type="email" label="Email" icon="envelope" :value="old('email')"
                      autocomplete="email" autofocus />

        <button type="submit" class="btn btn-dark btn-lg w-100 btn-auth mt-2">
            <span data-busy-text="Sending...">Email me a reset link</span>
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </button>
    </form>

    <p class="auth-switch"><a href="{{ route('login') }}">Back to log in</a></p>
@endsection
