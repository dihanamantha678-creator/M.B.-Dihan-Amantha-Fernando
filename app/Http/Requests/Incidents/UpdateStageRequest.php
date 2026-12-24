<?php

namespace App\Http\Requests\Incidents;

use App\Enums\IncidentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The "Update the stage" form (FR-41, FR-42, FR-43). */
class UpdateStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Asks IncidentPolicy::updateStage(): government officers, or the routed departments' officers.
        return $this->user()->can('updateStage', $this->route('incident'));
    }

    public function rules(): array
    {
        // The choices allowed after the stage the officer saw (FR-41). If the incident has moved
        // on since, Incident::changeStage() notices and changes nothing.
        $seen = IncidentStatus::tryFrom((string) $this->input('from'));
        $choices = array_map(fn (IncidentStatus $s) => $s->value, $seen?->officerChoices() ?? []);

        return [
            'from' => ['required', Rule::enum(IncidentStatus::class)],
            'status' => ['required', Rule::in($choices)],
            // Closing an incident that never had a team: the reporter should know why.
            'note' => ['nullable', 'string', 'max:500', Rule::requiredIf(fn () => $this->closesWithoutTeam())],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'Choose the next stage.',
            'status.in' => 'That stage can\'t come next.',
            'note.required' => 'Say why it is closed without sending a team. The reporter sees this note.',
        ];
    }

    private function closesWithoutTeam(): bool
    {
        return $this->input('status') === IncidentStatus::Closed->value
            && $this->route('incident')->dispatches()->doesntExist();
    }
}
