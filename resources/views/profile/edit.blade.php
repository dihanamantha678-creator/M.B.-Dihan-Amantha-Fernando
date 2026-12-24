@extends('layouts.app')

@section('title', 'My profile')

@section('content')
    <h1 class="h3 mb-1">My profile</h1>
    <p class="text-muted">
        {{ $user->role->label() }}
        @if ($user->department) &middot; {{ $user->department->name }} @endif
        @if ($user->responseTeam) &middot; {{ $user->responseTeam->name }} @endif
    </p>

    <div class="row g-4">
        {{-- Profile details and home location (FR-03) --}}
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Details and home location</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('profile.update') }}" novalidate>
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <label for="name" class="form-label">Full name</label>
                            <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}"
                                   class="form-control @error('name') is-invalid @enderror">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-7">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}"
                                       class="form-control @error('email') is-invalid @enderror">
                                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-5">
                                <label for="phone" class="form-label">Mobile number</label>
                                <input type="tel" id="phone" name="phone" value="{{ old('phone', $user->phone) }}"
                                       class="form-control @error('phone') is-invalid @enderror">
                                @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="district" class="form-label">District</label>
                            <select id="district" name="district" class="form-select @error('district') is-invalid @enderror">
                                @foreach ($districts as $district)
                                    <option value="{{ $district }}" @selected(old('district', $user->district) === $district)>{{ $district }}</option>
                                @endforeach
                            </select>
                            @error('district') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Home location</label>
                            <div class="input-group">
                                <input type="text" name="latitude" value="{{ old('latitude', $user->latitude) }}" placeholder="Latitude"
                                       class="form-control @error('latitude') is-invalid @enderror">
                                <input type="text" name="longitude" value="{{ old('longitude', $user->longitude) }}" placeholder="Longitude"
                                       class="form-control @error('longitude') is-invalid @enderror">
                                <button type="button" class="btn btn-outline-secondary" data-gps-fill>
                                    <i class="bi bi-crosshair"></i> Use my location
                                </button>
                            </div>
                            <div class="form-text" data-gps-status>Alerts are sent to people near this point. Leave both empty to use your district centre.</div>
                            @error('latitude') <div class="text-danger small">{{ $message }}</div> @enderror
                            @error('longitude') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>

                        <button type="submit" class="btn btn-dark">Save details</button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Change password (needs the current password first) --}}
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Change password</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('profile.password') }}" novalidate>
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <label for="current_password" class="form-label">Current password</label>
                            <input type="password" id="current_password" name="current_password" autocomplete="current-password"
                                   class="form-control @error('current_password', 'password') is-invalid @enderror">
                            @error('current_password', 'password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label for="new_password" class="form-label">New password</label>
                            <input type="password" id="new_password" name="password" autocomplete="new-password"
                                   class="form-control @error('password', 'password') is-invalid @enderror">
                            <div class="form-text">At least 8 characters, with letters and numbers.</div>
                            @error('password', 'password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label for="new_password_confirmation" class="form-label">Confirm new password</label>
                            <input type="password" id="new_password_confirmation" name="password_confirmation" autocomplete="new-password"
                                   class="form-control">
                        </div>

                        <button type="submit" class="btn btn-outline-dark">Change password</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
