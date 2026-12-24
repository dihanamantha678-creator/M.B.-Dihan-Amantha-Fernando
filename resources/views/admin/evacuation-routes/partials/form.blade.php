{{--
| Shared by "Add an evacuation route" and its edit page (FR-49).
| The points box is the real form field: one "latitude, longitude" per line, from the danger
| side to the safe end. The map (resources/js/map-picker.js) adds a line to it for each click
| and draws what is in it, so the route can be made with a mouse, a keyboard, or by pasting.
--}}
@csrf

<div class="row g-3 mb-3">
    <div class="col-md-7">
        <label for="name" class="form-label">Name</label>
        <input type="text" id="name" name="name" value="{{ old('name', $evacuationRoute->name) }}" maxlength="150"
               class="form-control @error('name') is-invalid @enderror" aria-describedby="name-help">
        <div id="name-help" class="form-text">Say where it goes from and to, for example "Galle coast to Karapitiya".</div>
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-5">
        <label for="district" class="form-label">District</label>
        <select id="district" name="district" class="form-select @error('district') is-invalid @enderror" data-picker-district>
            <option value="">Choose...</option>
            @foreach (array_keys(config('dmeas.districts')) as $district)
                <option value="{{ $district }}" @selected(old('district', $evacuationRoute->district) === $district)>{{ $district }}</option>
            @endforeach
        </select>
        @error('district') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

<div class="mb-3">
    <label for="description" class="form-label">What it is for <span class="text-muted fw-normal">(optional)</span></label>
    <input type="text" id="description" name="description" value="{{ old('description', $evacuationRoute->description) }}" maxlength="500"
           class="form-control @error('description') is-invalid @enderror" aria-describedby="description-help">
    <div id="description-help" class="form-text">For example "Flood route away from the canal towards higher ground."</div>
    @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label for="department_id" class="form-label">Planned by <span class="text-muted fw-normal">(optional)</span></label>
        <select id="department_id" name="department_id" class="form-select @error('department_id') is-invalid @enderror">
            <option value="">No department</option>
            @foreach ($departments as $department)
                <option value="{{ $department->id }}" @selected((string) old('department_id', $evacuationRoute->department_id) === (string) $department->id)>{{ $department->name }}</option>
            @endforeach
        </select>
        @error('department_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="facility_id" class="form-label">Ends at <span class="text-muted fw-normal">(optional)</span></label>
        <select id="facility_id" name="facility_id" class="form-select @error('facility_id') is-invalid @enderror" aria-describedby="facility-help">
            <option value="">Open ground, not a building</option>
            @foreach ($facilities->groupBy('district') as $district => $places)
                <optgroup label="{{ $district }}">
                    @foreach ($places as $place)
                        <option value="{{ $place->id }}" @selected((string) old('facility_id', $evacuationRoute->facility_id) === (string) $place->id)>{{ $place->name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        <div id="facility-help" class="form-text">The shelter or hospital at the safe end, if there is one.</div>
        @error('facility_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

<fieldset class="mb-4" data-route-drawer data-districts='@json(config('dmeas.districts'))'>
    <legend class="form-label fs-6 fw-normal mb-1">The route</legend>
    <p class="form-text mt-0">
        Click the map from the danger side to the safe end: each click adds a point. Then
        <strong>Follow the roads</strong> turns your clicks into a line along real roads and paths.
        The last point gets the flag that marks the safe end.
    </p>
    <div class="map-picker mb-2" data-route-map role="application" aria-label="Map: click to add points to the route"></div>
    <div class="d-flex flex-wrap gap-2 mb-2">
        <button type="button" class="btn btn-sm btn-dark" data-route-roads>
            <i class="bi bi-signpost-2" aria-hidden="true"></i> Follow the roads
        </button>
        <button type="button" class="btn btn-sm btn-outline-dark" data-route-undo>Undo last point</button>
        <button type="button" class="btn btn-sm btn-outline-dark" data-route-reverse>Swap start and safe end</button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-route-clear>Clear</button>
    </div>
    <p class="form-text" data-route-status role="status"></p>

    <label for="points" class="form-label small">Points, one per line: latitude, longitude</label>
    <textarea id="points" name="points" rows="6" spellcheck="false"
              class="form-control font-monospace small @error('points') is-invalid @enderror">{{ old('points', $points) }}</textarea>
    @error('points')
        <div class="invalid-feedback">
            @foreach ($errors->get('points') as $problem)
                <div>{{ $problem }}</div>
            @endforeach
        </div>
    @enderror
</fieldset>
