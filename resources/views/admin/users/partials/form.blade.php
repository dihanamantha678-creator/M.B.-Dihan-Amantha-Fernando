{{--
| Shared by the "Add staff account" and "Edit" pages (FR-07).
| $user is a new, unsaved User on the create page. $isSelf is true when an admin edits their own account.
--}}
@csrf

<div class="mb-3">
    <label for="name" class="form-label">Full name</label>
    <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" autocomplete="off"
           class="form-control @error('name') is-invalid @enderror">
    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="row g-3 mb-3">
    <div class="col-md-7">
        <label for="email" class="form-label">Email</label>
        <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="off"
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

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label for="role" class="form-label">Role</label>
        @if ($isSelf)
            {{-- An admin cannot change their own role, so it is shown but cannot be edited. --}}
            <input type="hidden" name="role" value="{{ $user->role->value }}">
            <input type="text" id="role" value="{{ $user->role->label() }}" class="form-control" readonly
                   aria-describedby="role-help">
            <div id="role-help" class="form-text">You can't change your own role.</div>
        @else
            <select id="role" name="role" class="form-select @error('role') is-invalid @enderror" data-role-select>
                <option value="" disabled @selected(! old('role', $user->role?->value))>Choose a role</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->value }}" @selected(old('role', $user->role?->value) === $role->value)>{{ $role->label() }}</option>
                @endforeach
            </select>
        @endif
        @error('role') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="district" class="form-label">District</label>
        <select id="district" name="district" class="form-select @error('district') is-invalid @enderror">
            <option value="" disabled @selected(! old('district', $user->district))>Choose a district</option>
            @foreach ($districts as $district)
                <option value="{{ $district }}" @selected(old('district', $user->district) === $district)>{{ $district }}</option>
            @endforeach
        </select>
        @error('district') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

@unless ($isSelf)
    {{-- Shown only for department officers (app.js hides it for other roles). --}}
    <div class="mb-3" data-role-field="department_officer">
        <label for="department_id" class="form-label">Department</label>
        <select id="department_id" name="department_id" class="form-select @error('department_id') is-invalid @enderror"
                aria-describedby="department-help">
            <option value="">Choose a department</option>
            @foreach ($departments as $department)
                <option value="{{ $department->id }}" @selected((string) old('department_id', $user->department_id) === (string) $department->id)>{{ $department->name }}</option>
            @endforeach
        </select>
        <div id="department-help" class="form-text">Department officers handle the incidents routed to this department.</div>
        @error('department_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    {{-- Shown only for emergency responders. Teams are grouped by their department. --}}
    <div class="mb-3" data-role-field="responder">
        <label for="response_team_id" class="form-label">Response team</label>
        <select id="response_team_id" name="response_team_id" class="form-select @error('response_team_id') is-invalid @enderror"
                aria-describedby="team-help">
            <option value="">Choose a team</option>
            @foreach ($departments as $department)
                @if ($department->responseTeams->isNotEmpty())
                    <optgroup label="{{ $department->name }}">
                        @foreach ($department->responseTeams as $team)
                            <option value="{{ $team->id }}" @selected((string) old('response_team_id', $user->response_team_id) === (string) $team->id)>{{ $team->name }}</option>
                        @endforeach
                    </optgroup>
                @endif
            @endforeach
        </select>
        <div id="team-help" class="form-text">The responder's department is taken from their team.</div>
        @error('response_team_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
@endunless
