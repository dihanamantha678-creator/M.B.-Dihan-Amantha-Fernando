@extends('layouts.guest')

@section('title', 'Choose a new password')

@section('content')
    <h1 class="auth-title">Choose a new password</h1>
    <p class="auth-lead">Pick a password you don't use anywhere else.</p>

    <form method="POST" action="{{ route('password.store') }}" novalidate data-busy>
        @csrf
        {{-- The one-time token from the email link proves this person received the email. --}}
        <input type="hidden" name="token" value="{{ $token }}">

        <x-auth-field name="email" type="email" label="Email" icon="envelope" :value="old('email', $email)"
                      autocomplete="email" />
        <x-auth-field name="password" type="password" label="New password" icon="lock" :toggle="true"
                      hint="At least 8 characters, with letters and numbers." autocomplete="new-password" autofocus />
        <x-auth-field name="password_confirmation" type="password" label="Confirm new password" icon="lock" :toggle="true"
                      autocomplete="new-password" />

        <button type="submit" class="btn btn-dark btn-lg w-100 btn-auth mt-2">
            <span data-busy-text="Saving...">Save new password</span>
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </button>
    </form>
@endsection
