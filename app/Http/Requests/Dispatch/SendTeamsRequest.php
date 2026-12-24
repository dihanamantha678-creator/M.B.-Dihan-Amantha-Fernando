<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The "Send a team" form (FR-35): one or more teams from the officer's own department. */
class SendTeamsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Asks IncidentPolicy::sendTeams(): department officers, on incidents routed to them.
        return $this->user()->can('sendTeams', $this->route('incident'));
    }

    public function rules(): array
    {
        return [
            'teams' => ['required', 'array'],
            // Each id must be a team of this officer's department. Whether it is still
            // available is checked later, under a lock, by Incident::dispatchTeams().
            'teams.*' => ['integer', 'distinct',
                Rule::exists('response_teams', 'response_team_id')->where('department_id', $this->user()->department_id)],
        ];
    }

    public function messages(): array
    {
        return [
            'teams.required' => 'Tick at least one team to send.',
            'teams.*.exists' => 'Choose teams from your own department.',
        ];
    }
}
