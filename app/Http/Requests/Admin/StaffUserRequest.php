<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Models\ResponseTeam;
use App\Support\Districts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Rules for the admin's "add staff account" and "edit account" forms (FR-07).
 *
 * Who needs what:
 *  - Emergency responder: a response team (their department comes from the team)
 *  - Department officer: a department
 *  - Government officer and administrator: neither
 */
class StaffUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route already lets only admins in (role:admin). This is a second lock on the door.
        return $this->user()->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
    }

    public function rules(): array
    {
        $editing = $this->route('user'); // the account being edited, or null on the create page

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($editing)],
            'phone' => ['required', 'regex:/^0\d{9}$/'],
            // New accounts made by an admin are always staff. Civilians register themselves.
            'role' => ['required', $editing
                ? Rule::enum(Role::class)
                : Rule::enum(Role::class)->except([Role::Civilian])],
            'district' => ['required', Rule::in(Districts::names())],
            'department_id' => ['nullable', 'required_if:role,'.Role::DepartmentOfficer->value, 'exists:departments,department_id'],
            'response_team_id' => ['nullable', 'required_if:role,'.Role::Responder->value, 'exists:response_teams,response_team_id'],
        ];
    }

    /** Extra check after the rules: an admin cannot change their own role and lock themselves out. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $editing = $this->route('user');

                if ($editing && $this->user()->is($editing) && $this->input('role') !== Role::Admin->value) {
                    $validator->errors()->add('role', 'You cannot change your own role. Ask another administrator.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a 10-digit Sri Lankan phone number, for example 0771234567.',
            'department_id.required_if' => 'Choose the department this officer works in.',
            'response_team_id.required_if' => 'Choose the response team this responder belongs to.',
        ];
    }

    /** The validated values, with department and team made to match the role. */
    public function staffAttributes(): array
    {
        $data = $this->safe()->only(['name', 'email', 'phone', 'role', 'district']);
        $role = Role::from($data['role']);

        $data['department_id'] = null;
        $data['response_team_id'] = null;

        if ($role === Role::DepartmentOfficer) {
            $data['department_id'] = (int) $this->validated('department_id');
        }

        if ($role === Role::Responder) {
            $team = ResponseTeam::findOrFail($this->validated('response_team_id'));
            $data['response_team_id'] = $team->id;
            $data['department_id'] = $team->department_id; // a responder works for their team's department
        }

        return $data;
    }
}
