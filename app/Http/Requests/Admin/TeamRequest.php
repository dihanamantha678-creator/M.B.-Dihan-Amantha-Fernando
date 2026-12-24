<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add a response team to a department, or rename one (FR-33). Only admins reach it. */
class TeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // The department page has several team forms. Each gets its own error bag, so a
        // mistake shows under the form it came from: "newTeam", or "team5" for team 5.
        $team = $this->route('team');
        $this->errorBag = $team ? "team{$team->id}" : 'newTeam';
    }

    public function rules(): array
    {
        $team = $this->route('team');
        $departmentId = $team?->department_id ?? $this->route('department')->id;

        $rules = [
            // Two teams of one department can't share a name; teams of different departments can.
            'name' => ['required', 'string', 'max:100',
                Rule::unique('response_teams', 'name')->where('department_id', $departmentId)->ignore($team)],
        ];

        // A new team may start with a base location. After that, its department's officers and
        // its responders keep the location up to date (FR-37).
        if (! $team) {
            $rules['latitude'] = ['nullable', 'required_with:longitude', 'numeric', 'between:5.8,9.9'];
            $rules['longitude'] = ['nullable', 'required_with:latitude', 'numeric', 'between:79.5,82.0'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'This department already has a team with this name.',
            'latitude.between' => 'This location is outside Sri Lanka.',
            'longitude.between' => 'This location is outside Sri Lanka.',
            'latitude.required_with' => 'Enter both numbers, or leave both empty.',
            'longitude.required_with' => 'Enter both numbers, or leave both empty.',
        ];
    }
}
