{{--
| Shared by "Add a shelter or hospital" and its edit page (FR-49).
| $facility is a new, unsaved Facility on the add page. $departments is the list for "Run by".
| The map picker (resources/js/map-picker.js) fills the latitude and longitude boxes;
| the boxes still work on their own, by typing.
--}}
@csrf
@php
    $type = old('type', $facility->type?->value);
@endphp

<fieldset class="mb-3">
    <legend class="form-label fs-6 fw-normal mb-1">Type</legend>
    @foreach (\App\Enums\FacilityType::cases() as $option)
        <div class="form-check form-check-inline">
            <input class="form-check-input @error('type') is-invalid @enderror" type="radio" name="type" id="type-{{ $option->value }}"
                   value="{{ $option->value }}" @checked($type === $option->value)>
            <label class="form-check-label" for="type-{{ $option->value }}">{{ $option->label() }}</label>
        </div>
    @endforeach
    @error('type') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
</fieldset>

<div class="row g-3 mb-3">
    <div class="col-md-7">
        <label for="name" class="form-label">Name</label>
        <input type="text" id="name" name="name" value="{{ old('name', $facility->name) }}" maxlength="150"
               class="form-control @error('name') is-invalid @enderror">
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-5">
        <label for="district" class="form-label">District</label>
        <select id="district" name="district" class="form-select @error('district') is-invalid @enderror" data-picker-district>
            <option value="">Choose...</option>
            @foreach (array_keys(config('dmeas.districts')) as $district)
                <option value="{{ $district }}" @selected(old('district', $facility->district) === $district)>{{ $district }}</option>
            @endforeach
        </select>
        @error('district') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

<div class="mb-3">
    <label for="address" class="form-label">Address <span class="text-muted fw-normal">(optional)</span></label>
    <input type="text" id="address" name="address" value="{{ old('address', $facility->address) }}" maxlength="255"
           class="form-control @error('address') is-invalid @enderror">
    @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="mb-3">
    <label for="department_id" class="form-label">Run by <span class="text-muted fw-normal">(optional)</span></label>
    <select id="department_id" name="department_id" class="form-select @error('department_id') is-invalid @enderror" aria-describedby="department-help">
        <option value="">No department</option>
        @foreach ($departments as $department)
            <option value="{{ $department->id }}" @selected((string) old('department_id', $facility->department_id) === (string) $department->id)>{{ $department->name }}</option>
        @endforeach
    </select>
    <div id="department-help" class="form-text">The department in charge of this place. It shows on the map.</div>
    @error('department_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<fieldset class="mb-3">
    <legend class="form-label fs-6 fw-normal mb-1">Location</legend>
    <p class="form-text mt-0">Click the map where the entrance is, or drag the pin. Choosing a district moves the map there.</p>
    <div class="map-picker mb-2" data-place-picker data-districts='@json(config('dmeas.districts'))'
         data-type="{{ $type ?: 'shelter' }}" role="application" aria-label="Map: click to place the pin"></div>
    <div class="row g-3">
        <div class="col-sm-6">
            <label for="latitude" class="form-label small">Latitude</label>
            <input type="text" inputmode="decimal" id="latitude" name="latitude" value="{{ old('latitude', $facility->latitude !== null ? (float) $facility->latitude : '') }}"
                   class="form-control @error('latitude') is-invalid @enderror">
            @error('latitude') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-sm-6">
            <label for="longitude" class="form-label small">Longitude</label>
            <input type="text" inputmode="decimal" id="longitude" name="longitude" value="{{ old('longitude', $facility->longitude !== null ? (float) $facility->longitude : '') }}"
                   class="form-control @error('longitude') is-invalid @enderror">
            @error('longitude') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    </div>
    <button type="button" class="btn btn-sm btn-outline-dark mt-2" data-gps-fill data-rough-after="100000"
            data-blocked-message="Location was blocked. Click the map or type the numbers instead.">
        <i class="bi bi-crosshair" aria-hidden="true"></i> Use this device's location
    </button>
    <p class="form-text mb-0" data-gps-status role="status"></p>
</fieldset>

<div class="row g-3 mb-4">
    <div class="col-sm-5">
        <label for="capacity" class="form-label">Capacity <span class="text-muted fw-normal">(optional)</span></label>
        <div class="input-group">
            <input type="number" id="capacity" name="capacity" min="1" step="1" value="{{ old('capacity', $facility->capacity) }}"
                   class="form-control @error('capacity') is-invalid @enderror" aria-describedby="capacity-unit">
            <span class="input-group-text" id="capacity-unit">people</span>
            @error('capacity') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    </div>
    <div class="col-sm-7">
        <label for="phone" class="form-label">Phone <span class="text-muted fw-normal">(optional)</span></label>
        <input type="tel" id="phone" name="phone" value="{{ old('phone', $facility->phone) }}" maxlength="20"
               class="form-control @error('phone') is-invalid @enderror">
        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>
