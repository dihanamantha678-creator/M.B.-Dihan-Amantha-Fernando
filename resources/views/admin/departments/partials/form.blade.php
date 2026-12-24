{{--
| Shared by "Add a department" and the department page (FR-33).
| $department is a new, unsaved Department on the add page.
--}}
@csrf

<div class="row g-3 mb-3">
    <div class="col-md-8">
        <label for="name" class="form-label">Name</label>
        <input type="text" id="name" name="name" value="{{ old('name', $department->name) }}" maxlength="100"
               class="form-control @error('name') is-invalid @enderror">
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="code" class="form-label">Code</label>
        @if ($department->exists)
            {{-- Set once: the system finds departments by their code. --}}
            <input type="text" id="code" value="{{ $department->code }}" class="form-control" readonly aria-describedby="code-help">
            <div id="code-help" class="form-text">The code can't be changed: the system uses it to find the department.</div>
        @else
            <input type="text" id="code" name="code" value="{{ old('code') }}" maxlength="20" aria-describedby="code-help"
                   class="form-control text-uppercase @error('code') is-invalid @enderror">
            @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div id="code-help" class="form-text">Short capitals, for example FIRE. It can't be changed later.</div>
        @endif
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-5">
        <label for="phone" class="form-label">Phone <span class="text-muted fw-normal">(optional)</span></label>
        <input type="tel" id="phone" name="phone" value="{{ old('phone', $department->phone) }}" maxlength="15"
               class="form-control @error('phone') is-invalid @enderror">
        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-7">
        <label for="email" class="form-label">Email <span class="text-muted fw-normal">(optional)</span></label>
        <input type="email" id="email" name="email" value="{{ old('email', $department->email) }}"
               class="form-control @error('email') is-invalid @enderror">
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>
