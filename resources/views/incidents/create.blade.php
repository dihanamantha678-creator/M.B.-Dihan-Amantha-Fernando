@extends('layouts.app')

@section('title', 'Report an emergency')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <h1 class="page-title mb-1">Report an emergency</h1>
            <p class="text-muted mb-4">
                In danger right now? Call <a href="tel:119">119</a> or <a href="tel:117">117</a> first, then send this report.
            </p>

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">Please check the parts of the form marked in red.</div>
            @endif

            {{-- multipart/form-data: needed to send files. Without it the browser sends only the file names. --}}
            <form method="POST" action="{{ route('incidents.store') }}" class="report-form" enctype="multipart/form-data"
                  data-sending-label="Sending report..." novalidate>
                @csrf

                {{-- 1. Disaster type (FR-10). Big buttons are quicker than a list on a phone (NFR-14). --}}
                <fieldset class="panel">
                    <legend>1. What is happening?</legend>
                    <div class="type-grid">
                        @foreach ($disasterTypes as $type)
                            <div class="type-option">
                                <input type="radio" name="disaster_type_id" id="type-{{ $type->id }}" value="{{ $type->id }}"
                                       @checked((string) old('disaster_type_id') === (string) $type->id)>
                                <label for="type-{{ $type->id }}">
                                    <i class="bi bi-{{ $type->icon() }}" aria-hidden="true"></i>
                                    {{ $type->name }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                    @error('disaster_type_id') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                </fieldset>

                {{-- 2. Severity 1 to 5 (FR-10) --}}
                <fieldset class="panel">
                    <legend>2. How serious is it?</legend>
                    <div class="severity-scale">
                        @foreach ($severities as $severity)
                            <input type="radio" class="btn-check" name="severity" id="severity-{{ $severity->value }}"
                                   value="{{ $severity->value }}" @checked((int) old('severity') === $severity->value)>
                            <label class="btn btn-outline-dark" for="severity-{{ $severity->value }}">
                                <span class="severity-number">{{ $severity->value }}</span>
                                <span class="severity-name">{{ $severity->label() }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="form-text mb-0 mt-2">1 Minor: little damage, nobody hurt. 3 Serious: people or homes at risk. 5 Critical: lives in danger right now.</p>
                    @error('severity') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                </fieldset>

                {{-- 3. Location (FR-11): GPS first; without it, the district centre plus a written place. --}}
                <fieldset class="panel">
                    <legend>3. Where is it?</legend>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <button type="button" class="btn btn-outline-dark" data-gps-fill
                                data-rough-after="{{ config('dmeas.rough_location_m') }}"
                                data-rough-message="Write the nearest road or landmark below so officers can find the place."
                                data-blocked-message="Location was blocked. Write the nearest road or landmark below so officers can find the place.">
                            <i class="bi bi-crosshair" aria-hidden="true"></i> Use my current location
                        </button>
                        @if ($user->hasCoordinates())
                            <button type="button" class="btn btn-link" data-fill-coords
                                    data-lat="{{ $user->latitude }}" data-lng="{{ $user->longitude }}">Use my home location</button>
                        @endif
                    </div>
                    {{-- aria-live: screen readers read the message out when it changes. --}}
                    <p class="form-text mt-0" data-gps-status aria-live="polite">Your phone's GPS shows officers the exact spot.</p>
                    {{-- Filled in by resources/js/app.js: where the position came from and how accurate it is. --}}
                    <input type="hidden" name="location_source" value="{{ old('location_source') }}">
                    <input type="hidden" name="location_accuracy" value="{{ old('location_accuracy') }}">

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label for="latitude" class="form-label small mb-1">Latitude</label>
                            <input type="text" id="latitude" name="latitude" inputmode="decimal" value="{{ old('latitude') }}"
                                   class="form-control @error('latitude') is-invalid @enderror">
                            @error('latitude') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-6">
                            <label for="longitude" class="form-label small mb-1">Longitude</label>
                            <input type="text" id="longitude" name="longitude" inputmode="decimal" value="{{ old('longitude') }}"
                                   class="form-control @error('longitude') is-invalid @enderror">
                            @error('longitude') <div class="invalid-feedback">{{ $message }}</div> @enderror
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

                    <div>
                        <label for="location_note" class="form-label">Nearest road or landmark</label>
                        <input type="text" id="location_note" name="location_note" value="{{ old('location_note') }}" maxlength="255"
                               placeholder="For example: Galle Road, near the clock tower" aria-describedby="note-help"
                               class="form-control @error('location_note') is-invalid @enderror">
                        <div id="note-help" class="form-text">Needed when your location cannot be shared.</div>
                        @error('location_note') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </fieldset>

                {{-- 4. Description (FR-10) --}}
                <fieldset class="panel">
                    <legend>4. What happened?</legend>
                    <label for="description" class="visually-hidden">What happened</label>
                    <textarea id="description" name="description" rows="4" maxlength="2000"
                              placeholder="What do you see? How many people are affected? Is anyone hurt?"
                              class="form-control @error('description') is-invalid @enderror">{{ old('description') }}</textarea>
                    @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </fieldset>

                {{-- 5. Evidence (FR-14, FR-15). Checked here by JavaScript for quick feedback, and again on the server. --}}
                @php
                    $maxFiles = config('dmeas.uploads.max_files');
                    $maxMb = config('dmeas.uploads.max_size_kb') / 1024;
                @endphp
                <fieldset class="panel">
                    <legend>5. Photos or videos <span class="legend-optional">(optional)</span></legend>
                    <label for="media" class="form-label">Add up to {{ $maxFiles }} files</label>
                    <input type="file" id="media" name="media[]" multiple
                           accept=".jpg,.jpeg,.png,.mp4,image/jpeg,image/png,video/mp4"
                           data-media-input data-max-files="{{ $maxFiles }}" data-max-mb="{{ $maxMb }}"
                           aria-describedby="media-help"
                           @class(['form-control', 'is-invalid' => $errors->has('media') || $errors->has('media.*')])>
                    <div id="media-help" class="form-text">
                        JPG or PNG photos and MP4 videos, up to {{ $maxMb }} MB each. Only you and officers can see them.
                    </div>
                    <p class="small text-danger mb-0 mt-2" data-media-error aria-live="polite"></p>
                    <ul class="media-preview" data-media-preview></ul>

                    @error('media') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                    @foreach ($errors->get('media.*') as $messages)
                        <div class="text-danger small mt-2">{{ $messages[0] }}</div>
                    @endforeach
                    @if ($errors->any())
                        {{-- Browsers never refill a file picker after an error. --}}
                        <p class="form-text mb-0">If you chose files before, please choose them again.</p>
                    @endif
                </fieldset>

                @if ($user->isOfficer())
                    <p class="form-note">Reports from officers are verified automatically and go straight to Under Investigation.</p>
                @endif

                <button type="submit" class="btn btn-report">
                    <i class="bi bi-send" aria-hidden="true"></i> Send report
                </button>
            </form>
        </div>
    </div>
@endsection
