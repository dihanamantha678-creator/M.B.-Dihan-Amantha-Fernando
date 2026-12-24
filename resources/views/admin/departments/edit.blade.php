@extends('layouts.app')

@section('title', $department->name)

@section('content')
    @php($newTeam = $errors->getBag('newTeam'))

    <a href="{{ route('admin.departments.index') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> Departments</a>
    <h1 class="page-title mt-2 mb-1">{{ $department->name }}</h1>
    <p class="text-muted mb-4">
        {{ $department->code }}.
        {{ $officers->count() }} {{ Str::plural('officer', $officers->count()) }}{{ $officers->isNotEmpty() ? ': '.$officers->pluck('name')->join(', ') : '' }}.
    </p>

    <div class="row g-4">
        <div class="col-lg-8">
            {{-- FR-33: response teams. A team's location is kept up to date by its officers and responders (FR-37). --}}
            <section class="panel mb-4" aria-labelledby="teams-title">
                <h2 id="teams-title" class="panel-title">Response teams</h2>

                @if ($department->responseTeams->isEmpty())
                    <p class="text-muted">No teams yet. Add the first one below.</p>
                @else
                    <ul class="team-list mb-0">
                        @foreach ($department->responseTeams as $team)
                            @php($bag = $errors->getBag('team'.$team->id))
                            @php($blocker = $team->removalBlocker()) {{-- the same check the server makes --}}
                            <li class="team-row d-block">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                    <div>
                                        <span class="team-name">{{ $team->name }}</span>
                                        <span class="badge {{ $team->status->badgeClass() }}">{{ $team->status->label() }}</span>
                                        <p class="report-meta">
                                            {{ $team->members->isEmpty() ? 'No responders yet.' : 'Responders: '.$team->members->pluck('name')->join(', ').'.' }}
                                            Sent {{ $team->dispatches_count }} {{ Str::plural('time', $team->dispatches_count) }}.
                                            @unless ($team->hasCoordinates()) No location yet. @endunless
                                        </p>
                                    </div>
                                    @if (! $blocker)
                                        <form method="POST" action="{{ route('admin.teams.destroy', $team) }}"
                                              data-confirm="Remove {{ $team->name }}? It has never been sent anywhere, so nothing else changes.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                        </form>
                                    @endif
                                </div>

                                <details class="team-location-form" @if ($bag->any()) open @endif>
                                    <summary>Rename</summary>
                                    <form method="POST" action="{{ route('admin.teams.update', $team) }}" class="d-flex flex-wrap align-items-start gap-2 mt-2" novalidate>
                                        @csrf
                                        @method('PUT')
                                        <div class="flex-grow-1">
                                            <label for="team-name-{{ $team->id }}" class="visually-hidden">New name for {{ $team->name }}</label>
                                            <input type="text" id="team-name-{{ $team->id }}" name="name" maxlength="100"
                                                   value="{{ $bag->any() ? old('name') : $team->name }}"
                                                   @class(['form-control', 'form-control-sm', 'is-invalid' => $bag->has('name')])>
                                            @if ($bag->has('name')) <div class="invalid-feedback">{{ $bag->first('name') }}</div> @endif
                                        </div>
                                        <button type="submit" class="btn btn-sm btn-dark">Save name</button>
                                    </form>
                                    @if ($blocker)
                                        <p class="form-text mb-0">This team can't be removed. {{ $blocker }}</p>
                                    @endif
                                </details>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="panel" aria-labelledby="add-team-title">
                <h2 id="add-team-title" class="panel-title">Add a team</h2>
                <form method="POST" action="{{ route('admin.teams.store', $department) }}" novalidate>
                    @csrf
                    <div class="mb-3">
                        <label for="new-team-name" class="form-label">Team name</label>
                        <input type="text" id="new-team-name" name="name" maxlength="100" placeholder="For example: Fire Crew Galle"
                               value="{{ $newTeam->any() ? old('name') : '' }}"
                               @class(['form-control', 'is-invalid' => $newTeam->has('name')])>
                        @if ($newTeam->has('name')) <div class="invalid-feedback">{{ $newTeam->first('name') }}</div> @endif
                    </div>
                    <fieldset>
                        <legend class="form-label fs-6 mb-1">Base location <span class="text-muted fw-normal">(optional)</span></legend>
                        <div class="row g-2">
                            <div class="col-sm-6">
                                <label for="new-team-lat" class="form-label small">Latitude</label>
                                <input type="text" inputmode="decimal" id="new-team-lat" name="latitude" value="{{ $newTeam->any() ? old('latitude') : '' }}"
                                       @class(['form-control', 'is-invalid' => $newTeam->has('latitude')])>
                                @if ($newTeam->has('latitude')) <div class="invalid-feedback">{{ $newTeam->first('latitude') }}</div> @endif
                            </div>
                            <div class="col-sm-6">
                                <label for="new-team-lng" class="form-label small">Longitude</label>
                                <input type="text" inputmode="decimal" id="new-team-lng" name="longitude" value="{{ $newTeam->any() ? old('longitude') : '' }}"
                                       @class(['form-control', 'is-invalid' => $newTeam->has('longitude')])>
                                @if ($newTeam->has('longitude')) <div class="invalid-feedback">{{ $newTeam->first('longitude') }}</div> @endif
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-dark mt-2" data-gps-fill data-rough-after="100000"
                                data-blocked-message="Location was blocked. Type the numbers instead.">
                            <i class="bi bi-crosshair" aria-hidden="true"></i> Use this device's location
                        </button>
                        <p class="form-text mb-0" data-gps-status role="status"></p>
                    </fieldset>
                    <button type="submit" class="btn btn-dark mt-3">Add team</button>
                </form>
            </section>

            <form method="POST" action="{{ route('admin.departments.update', $department) }}" class="panel mt-4" novalidate>
                @method('PUT')
                <h2 class="panel-title">Details</h2>
                @include('admin.departments.partials.form')
                <button type="submit" class="btn btn-dark">Save changes</button>
            </form>
        </div>

        <div class="col-lg-4">
            <section class="panel" aria-labelledby="receives-title">
                <h2 id="receives-title" class="panel-title">Receives</h2>
                <p class="mb-2">
                    {{ $department->disasterTypes->isEmpty()
                        ? 'No disaster types yet, so this department gets no new incidents.'
                        : $department->disasterTypes->pluck('name')->join(', ', ' and ').'.' }}
                </p>
                <a href="{{ route('admin.routing.edit') }}">Change on the Routing page</a>
            </section>
        </div>
    </div>
@endsection
