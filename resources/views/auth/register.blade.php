@extends('layouts.guest')

@section('title', 'Register')
@section('long-form', 'yes')

@section('content')
    <h1 class="auth-title">Create a civilian account</h1>
    <p class="auth-lead">Your home location is used to send you alerts about disasters nearby.</p>

    <form method="POST" action="{{ route('register') }}" novalidate data-busy>
        @csrf

        <x-auth-field name="name" label="Full name" icon="person" :value="old('name')" autocomplete="name" autofocus />
        <x-auth-field name="email" type="email" label="Email" icon="envelope" :value="old('email')" autocomplete="email" />
        <x-auth-field name="phone" type="tel" label="Mobile number" icon="phone" :value="old('phone')"
                      placeholder="0771234567" autocomplete="tel" />

        <div class="mb-3">
            <label for="district" class="form-label">District</label>
            <select id="district" name="district" class="form-select @error('district') is-invalid @enderror">
                <option value="">Choose your district</option>
                @foreach ($districts as $district)
                    <option value="{{ $district }}" @selected(old('district') === $district)>{{ $district }}</option>
                @endforeach
            </select>
            @error('district') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label class="form-label">Home location <span class="text-muted small">(optional)</span></label>
            <div class="input-group">
                <input type="text" name="latitude" value="{{ old('latitude') }}" placeholder="Latitude"
                       class="form-control @error('latitude') is-invalid @enderror">
                <input type="text" name="longitude" value="{{ old('longitude') }}" placeholder="Longitude"
                       class="form-control @error('longitude') is-invalid @enderror">
                <button type="button" class="btn btn-outline-secondary" data-gps-fill>
                    <i class="bi bi-crosshair"></i> Use my location
                </button>
            </div>
            <div class="form-text" data-gps-status>If you leave this empty, your district centre is used.</div>
            @error('latitude') <div class="text-danger small">{{ $message }}</div> @enderror
            @error('longitude') <div class="text-danger small">{{ $message }}</div> @enderror
        </div>

        <x-auth-field name="password" type="password" label="Password" icon="lock" :toggle="true"
                      hint="At least 8 characters, with letters and numbers." autocomplete="new-password" />
        <x-auth-field name="password_confirmation" type="password" label="Confirm password" icon="lock" :toggle="true"
                      autocomplete="new-password" />

        <button type="submit" class="btn btn-dark btn-lg w-100 btn-auth mt-2">
            <span data-busy-text="Creating your account...">Create account</span>
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </button>
    </form>

    <p class="auth-switch">Already registered? <a href="{{ route('login') }}">Log in</a></p>
@endsection
